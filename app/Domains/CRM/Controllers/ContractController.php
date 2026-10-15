<?php

namespace App\Domains\CRM\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ServiceContract;
use Illuminate\Http\Request;

class ContractController extends Controller
{
    public function index(Request $request)
    {
        $contracts = ServiceContract::where('tenant_id',$request->attributes->get('tenant_id'))->get();
        return response()->json($contracts);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tenant_id' => 'required|uuid',
            'customer_id' => 'required|uuid',
            'property_id' => 'required|uuid',
            'cadence' => 'required|string',
            'start_date' => 'required|date',
            'recurring_amount' => 'nullable|numeric'
        ]);

        $tenant = $request->attributes->get('tenant_id');
        abort_unless(in_array($request->attributes->get('user_role'),['SUPER_ADMIN','MANAGER'],true),403,'Insufficient permissions');
        abort_unless(\App\Models\Customer::where('id',$validated['customer_id'])->whereHas('user',fn($q)=>$q->where('tenant_id',$tenant))->exists(),404,'Customer not found');
        abort_unless(\App\Models\Property::where('id',$validated['property_id'])->where('customer_id',$validated['customer_id'])->exists(),404,'Property not found');
        $validated['tenant_id']=$tenant;
        $contract = ServiceContract::create($validated);
        return response()->json($contract, 201);
    }
}
