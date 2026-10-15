<?php

namespace App\Domains\CRM\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $customers = Customer::whereHas('user', fn($q) => $q->where('tenant_id', $request->attributes->get('tenant_id')))->with(['user', 'properties'])->get();
        return response()->json($customers);
    }

    public function show(Request $request, $id)
    {
        $customer = Customer::whereHas('user', fn($q) => $q->where('tenant_id', $request->attributes->get('tenant_id')))->with([
            'user',
            'properties',
            'contracts',
            'jobs' => function ($query) {
                $query->orderBy('scheduled_start', 'asc');
            },
            'contactLogs' => function ($query) {
                $query->with('user')->orderBy('chronological_timestamp', 'desc');
            },
            'internalNotes' => function ($query) {
                $query->with('author')->orderBy('created_at', 'desc');
            }
        ])->find($id);

        if (!$customer) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json($customer);
    }
}
