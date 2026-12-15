<?php

namespace App\Domains\Sales\Controllers;

use App\Http\Controllers\Controller;

use App\Models\AutomatedFollowup;
use App\Models\Campaign;
use App\Models\Customer;
use Carbon\Carbon;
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

    /** Tenant of the authenticated caller (set by AuthenticateSession). */
    private function tenant(Request $request): string
    {
        $tenant = $request->attributes->get('tenant_id') ?? $request->user()?->tenant_id;
        abort_unless(is_string($tenant) && $tenant !== '', 401, 'Authentication required');
        return $tenant;
    }

    public function getCampaign(Request $request, string $id): JsonResponse
    {
        $campaign = Campaign::where('id', $id)->where('tenant_id', $this->tenant($request))->first();
        abort_unless($campaign, 404, 'Campaign not found');
        return response()->json($campaign);
    }

    /** Schedule an automated follow-up for one of the tenant's customers (camelCase body, as in Express). */
    public function scheduleFollowup(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            'customerId' => 'required|uuid',
            'campaignId' => 'nullable|uuid',
            'sequenceType' => 'required|string|max:100',
            'scheduledDate' => 'required|date',
        ]);
        abort_unless(
            Customer::where('id', $validated['customerId'])->whereHas('user', fn ($q) => $q->where('tenant_id', $tenant))->exists(),
            404, 'Customer not found'
        );
        if (!empty($validated['campaignId'])) {
            abort_unless(Campaign::where('id', $validated['campaignId'])->where('tenant_id', $tenant)->exists(), 404, 'Campaign not found');
        }
        $followup = AutomatedFollowup::create([
            'tenant_id' => $tenant,
            'customer_id' => $validated['customerId'],
            'campaign_id' => $validated['campaignId'] ?? null,
            'sequence_type' => trim($validated['sequenceType']),
            'scheduled_date' => Carbon::parse($validated['scheduledDate']),
            'sent_status' => 'pending',
        ]);
        return response()->json($followup, 201);
    }
}
