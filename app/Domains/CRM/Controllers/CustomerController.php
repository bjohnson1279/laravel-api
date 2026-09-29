<?php

namespace App\Domains\CRM\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $customers = Customer::with(['user', 'properties'])->get();
        return response()->json($customers);
    }

    public function show($id)
    {
        $customer = Customer::with([
            'user',
            'properties',
            'contracts',
            'jobs' => function ($query) {
                $query->orderBy('scheduledStart', 'asc');
            },
            'contactLogs' => function ($query) {
                $query->with('user')->orderBy('chronologicalTimestamp', 'desc');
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
