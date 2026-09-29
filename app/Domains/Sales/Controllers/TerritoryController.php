<?php

namespace App\Domains\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Territory;
use App\Models\DoNotKnockRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class TerritoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $territories = Territory::where('tenant_id', $tenantId)
            ->with(['assignedRep', 'canvassPins', 'doNotKnockRecords'])
            ->orderBy('created_at', 'desc')
            ->get();

        $enriched = $territories->map(function ($t) {
            $totalPins = $t->canvassPins->count();
            $pitched = $t->canvassPins->where('status', 'PITCHED')->count();
            $sold = $t->canvassPins->where('status', 'SOLD')->count();
            $notHome = $t->canvassPins->where('status', 'NOT_HOME')->count();
            $notInterested = $t->canvassPins->where('status', 'NOT_INTERESTED')->count();
            $dnkCount = $t->canvassPins->where('is_do_not_knock', true)->count() + $t->doNotKnockRecords->count();
            $conversionRate = $pitched > 0 ? (int)round(($sold / $pitched) * 100) : 0;
            $penetrationRate = $totalPins > 0 ? (int)round(($sold / $totalPins) * 100) : 0;

            $data = $t->toArray();
            $data['stats'] = [
                'totalPins' => $totalPins,
                'pitched' => $pitched,
                'sold' => $sold,
                'notHome' => $notHome,
                'notInterested' => $notInterested,
                'dnkCount' => $dnkCount,
                'conversionRate' => $conversionRate,
                'penetrationRate' => $penetrationRate,
            ];
            return $data;
        });

        return response()->json($enriched);
    }

    public function show($id): JsonResponse
    {
        $territory = Territory::with(['assignedRep', 'canvassPins.salesRep', 'doNotKnockRecords'])->find($id);
        if (!$territory) {
            return response()->json(['error' => 'Territory not found'], 404);
        }
        return response()->json($territory);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'assigned_rep_id' => 'nullable|uuid',
            'color' => 'nullable|string|max:50',
            'polygon_coordinates' => 'required|array',
            'quota_target' => 'nullable|numeric',
        ]);

        $territory = Territory::create(array_merge($validated, [
            'tenant_id' => $tenantId,
            'color' => $validated['color'] ?? '#3b82f6',
            'quota_target' => $validated['quota_target'] ?? 0.00,
            'is_active' => true,
        ]));

        return response()->json($territory->load('assignedRep'), 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $territory = Territory::find($id);
        if (!$territory) {
            return response()->json(['error' => 'Territory not found'], 404);
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'assigned_rep_id' => 'nullable|uuid',
            'color' => 'nullable|string|max:50',
            'polygon_coordinates' => 'nullable|array',
            'quota_target' => 'nullable|numeric',
            'is_active' => 'nullable|boolean',
        ]);

        $territory->update($validated);
        return response()->json($territory->load('assignedRep'));
    }

    public function destroy($id): JsonResponse
    {
        $territory = Territory::find($id);
        if (!$territory) {
            return response()->json(['error' => 'Territory not found'], 404);
        }
        $territory->delete();
        return response()->json(['success' => true, 'message' => 'Territory deleted successfully']);
    }

    public function getAnalytics($id): JsonResponse
    {
        $territory = Territory::with(['assignedRep', 'canvassPins', 'doNotKnockRecords'])->find($id);
        if (!$territory) {
            return response()->json(['error' => 'Territory not found'], 404);
        }

        $totalKnocked = $territory->canvassPins->count();
        $sold = $territory->canvassPins->where('status', 'SOLD')->count();
        $pitched = $territory->canvassPins->where('status', 'PITCHED')->count();
        $notHome = $territory->canvassPins->where('status', 'NOT_HOME')->count();
        $notInterested = $territory->canvassPins->where('status', 'NOT_INTERESTED')->count();
        $dnk = $territory->doNotKnockRecords->count();

        $quota = (float)($territory->quota_target ?? 0.0);
        $quotaAttainment = $quota > 0 ? (int)round(($sold / $quota) * 100) : 100;

        return response()->json([
            'territoryId' => $territory->id,
            'name' => $territory->name,
            'assignedRep' => $territory->assignedRep ? [
                'id' => $territory->assignedRep->id,
                'email' => $territory->assignedRep->email,
            ] : null,
            'quotaTarget' => $quota,
            'dealsClosed' => $sold,
            'quotaAttainmentPercent' => $quotaAttainment,
            'totalDoorsKnocked' => $totalKnocked,
            'leadsPitched' => $pitched,
            'notHomeCount' => $notHome,
            'notInterestedCount' => $notInterested,
            'doNotKnockCount' => $dnk,
            'penetrationRate' => $totalKnocked > 0 ? round(($sold / $totalKnocked) * 100, 2) : 0,
        ]);
    }

    public function getDoNotKnock(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $records = DoNotKnockRecord::where('tenant_id', $tenantId)
            ->with('territory')
            ->orderBy('created_at', 'desc')
            ->get();
        return response()->json($records);
    }

    public function storeDoNotKnock(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $validated = $request->validate([
            'address' => 'required|string|max:255',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'reason' => 'nullable|string|max:255',
            'territory_id' => 'nullable|uuid',
            'expires_at' => 'nullable|date',
        ]);

        $record = DoNotKnockRecord::create(array_merge($validated, [
            'tenant_id' => $tenantId,
            'reason' => $validated['reason'] ?? 'Customer Request',
            'created_at' => Carbon::now(),
        ]));

        return response()->json($record, 201);
    }

    public function destroyDoNotKnock($id): JsonResponse
    {
        $record = DoNotKnockRecord::find($id);
        if (!$record) {
            return response()->json(['error' => 'Record not found'], 404);
        }
        $record->delete();
        return response()->json(['success' => true, 'message' => 'Do Not Knock restriction removed']);
    }
}
