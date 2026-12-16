<?php

namespace App\Domains\Dispatch\Controllers;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\ChemicalApplicationLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class InventoryController extends Controller
{
    public function getItems(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $items = InventoryItem::where('tenant_id', $tenantId)->get();
        return response()->json($items);
    }

    public function createItem(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:100',
            'quantity' => 'nullable|integer',
            'minimum_threshold' => 'nullable|integer',
            'unit_cost' => 'nullable|numeric',
            'location' => 'nullable|string',
        ]);

        $item = InventoryItem::create(array_merge($validated, [
            'tenant_id' => $tenantId,
        ]));

        return response()->json($item, 201);
    }

    public function getPurchaseOrders(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $orders = PurchaseOrder::with(['item'])->where('tenant_id', $tenantId)->orderBy('created_at', 'desc')->get();
        return response()->json($orders);
    }

    public function createPurchaseOrder(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $validated = $request->validate([
            'item_id' => 'required|uuid',
            'quantity' => 'required|integer|min:1',
            'status' => 'nullable|string',
            'expected_delivery_date' => 'nullable|date',
        ]);

        $status = $validated['status'] ?? 'draft';
        $po = PurchaseOrder::create([
            'tenant_id' => $tenantId,
            'item_id' => $validated['item_id'],
            'quantity' => $validated['quantity'],
            'status' => $status,
            'expected_delivery_date' => isset($validated['expected_delivery_date'])
                ? Carbon::parse($validated['expected_delivery_date'])
                : Carbon::now()->addDays(7),
        ]);

        if (in_array(strtolower($status), ['received', 'delivered'], true)) {
            $item = InventoryItem::find($validated['item_id']);
            if ($item) {
                $item->quantity = (int)$item->quantity + (int)$validated['quantity'];
                $item->save();
            }
        }

        return response()->json($po, 201);
    }

    public function recordChemicalApplication(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_id' => 'required|uuid',
            'technician_id' => 'required|uuid',
            'chemical_name' => 'required|string|max:255',
            'quantity_used' => 'required|numeric|min:0.01',
            'unit' => 'required|string|max:50',
            'epa_registration_no' => 'nullable|string|max:100',
            'inventory_item_id' => 'nullable|uuid',
            'target_pests' => 'nullable',
            'weather_conditions' => 'nullable',
            'photo_url' => 'nullable|string',
        ]);

        $matchedItem = null;
        if (!empty($validated['inventory_item_id'])) {
            $matchedItem = InventoryItem::find($validated['inventory_item_id']);
        } elseif (!empty($validated['chemical_name'])) {
            $matchedItem = InventoryItem::where('name', 'ILIKE', '%' . $validated['chemical_name'] . '%')
                ->orWhere('name', 'LIKE', '%' . $validated['chemical_name'] . '%')
                ->first();
        }

        $inventoryUpdated = false;
        $lowStockWarning = false;
        $purchaseOrderDrafted = null;

        if ($matchedItem) {
            $qtyToDeduct = max(1, (int)round($validated['quantity_used']));
            $matchedItem->quantity = max(0, $matchedItem->quantity - $qtyToDeduct);
            $matchedItem->save();
            $inventoryUpdated = true;

            if ($matchedItem->quantity <= $matchedItem->minimum_threshold) {
                $lowStockWarning = true;
                $reorderQty = max($matchedItem->minimum_threshold * 2, 20);

                $purchaseOrderDrafted = PurchaseOrder::create([
                    'tenant_id' => $matchedItem->tenant_id,
                    'item_id' => $matchedItem->id,
                    'quantity' => $reorderQty,
                    'status' => 'draft',
                    'expected_delivery_date' => Carbon::now()->addDays(7),
                ]);
            }
        }

        $log = ChemicalApplicationLog::create([
            'job_id' => $validated['job_id'],
            'technician_id' => $validated['technician_id'],
            'chemical_name' => $validated['chemical_name'],
            'epa_registration_no' => $validated['epa_registration_no'] ?? null,
            'inventory_item_id' => $matchedItem ? $matchedItem->id : ($validated['inventory_item_id'] ?? null),
            'quantity_used' => $validated['quantity_used'],
            'unit' => $validated['unit'],
            'target_pests' => $validated['target_pests'] ?? null,
            'weather_conditions' => $validated['weather_conditions'] ?? null,
            'photo_url' => $validated['photo_url'] ?? null,
            'applied_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'log' => $log->load(['inventoryItem']),
            'inventory_updated' => $inventoryUpdated,
            'low_stock_warning' => $lowStockWarning,
            'purchase_order_drafted' => $purchaseOrderDrafted,
        ], 201);
    }

    /** Tenant of the authenticated caller (set by AuthenticateSession). */
    private function tenant(Request $request): string
    {
        $tenant = $request->attributes->get('tenant_id') ?? $request->user()?->tenant_id;
        abort_unless(is_string($tenant) && $tenant !== '', 401, 'Authentication required');
        return $tenant;
    }

    public function updateItemQuantity(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['quantityDelta' => 'required|integer']);
        $item = InventoryItem::where('id', $id)->where('tenant_id', $this->tenant($request))->first();
        abort_unless($item, 404, 'Item not found');
        $item->quantity = (int) $item->quantity + (int) $validated['quantityDelta'];
        $item->save();
        return response()->json($item);
    }

    /** Chemical applications of the caller's tenant: a log belongs to the tenant of its job. */
    public function getChemicalLogs(Request $request): JsonResponse
    {
        $validated = $request->validate(['jobId' => 'nullable|uuid', 'technicianId' => 'nullable|uuid']);
        $tenant = $this->tenant($request);
        $query = ChemicalApplicationLog::with(['job', 'technician', 'inventoryItem'])
            ->whereHas('job', fn ($q) => $q->where('tenant_id', $tenant));
        if (!empty($validated['jobId'])) $query->where('job_id', $validated['jobId']);
        if (!empty($validated['technicianId'])) $query->where('technician_id', $validated['technicianId']);
        return response()->json($query->orderBy('applied_at', 'desc')->get());
    }

    public function getEpaComplianceReport(Request $request): JsonResponse
    {
        $query = ChemicalApplicationLog::with(['job', 'technician', 'inventoryItem']);

        if ($request->filled('start_date')) {
            $query->where('applied_at', '>=', Carbon::parse($request->query('start_date')));
        }
        if ($request->filled('end_date')) {
            $query->where('applied_at', '<=', Carbon::parse($request->query('end_date')));
        }
        if ($request->filled('chemical_name')) {
            $chemName = $request->query('chemical_name');
            $query->where(function ($q) use ($chemName) {
                $q->where('chemical_name', 'ILIKE', "%{$chemName}%")
                  ->orWhere('chemical_name', 'LIKE', "%{$chemName}%");
            });
        }

        $records = $query->orderBy('applied_at', 'desc')->get();

        $summary = [];
        foreach ($records as $log) {
            $key = $log->chemical_name . '___' . ($log->epa_registration_no ?? 'N/A');
            if (!isset($summary[$key])) {
                $summary[$key] = [
                    'chemical_name' => $log->chemical_name,
                    'epa_registration_no' => $log->epa_registration_no ?? 'Pending / Unregistered',
                    'total_quantity' => 0.0,
                    'unit' => $log->unit,
                    'application_count' => 0,
                    'target_pests' => [],
                ];
            }

            $summary[$key]['total_quantity'] += (float)$log->quantity_used;
            $summary[$key]['application_count'] += 1;

            if (!empty($log->target_pests)) {
                $pests = is_array($log->target_pests) ? $log->target_pests : explode(',', $log->target_pests);
                foreach ($pests as $p) {
                    $trimmed = trim($p);
                    if ($trimmed && !in_array($trimmed, $summary[$key]['target_pests'])) {
                        $summary[$key]['target_pests'][] = $trimmed;
                    }
                }
            }
        }

        return response()->json([
            'total_applications' => $records->count(),
            'summary' => array_values($summary),
            'records' => $records,
        ]);
    }
}
