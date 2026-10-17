<?php

namespace App\Domains\Sales\Controllers;

use App\Http\Controllers\Controller;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class MarketingController extends Controller
{
    public function getCampaigns(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $campaigns = Campaign::where('tenant_id', $tenantId)->get();
        return response()->json($campaigns);
    }

    public function createCampaign(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'budget' => 'nullable|numeric',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);

        $campaign = Campaign::create(array_merge($validated, [
            'tenant_id' => $tenantId,
            'status' => 'draft'
        ]));

        return response()->json($campaign, 201);
    }
}
