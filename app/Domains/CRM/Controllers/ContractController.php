<?php

namespace App\Domains\CRM\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ServiceContract;
use Illuminate\Http\Request;

class ContractController extends Controller
{
    public function index()
    {
        $contracts = ServiceContract::all();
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

        $contract = ServiceContract::create($validated);
        return response()->json($contract, 201);
    }
}
