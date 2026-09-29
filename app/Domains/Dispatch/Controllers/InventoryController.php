<?php

namespace App\Domains\Dispatch\Controllers;

use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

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
}
