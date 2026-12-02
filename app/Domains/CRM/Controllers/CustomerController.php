<?php

namespace App\Domains\CRM\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Infrastructure\CRM\EloquentCustomerRepository;
use App\Application\CRM\GetCustomerListUseCase;
use App\Application\CRM\GetCustomerProfileUseCase;
use App\Application\CRM\UpdateCustomerPreferencesUseCase;
use App\Application\CRM\CalculateCustomerHealthScoreUseCase;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class CustomerController extends Controller
{
    private EloquentCustomerRepository $customerRepo;
    private GetCustomerListUseCase $getCustomerListUseCase;
    private GetCustomerProfileUseCase $getCustomerProfileUseCase;
    private UpdateCustomerPreferencesUseCase $updateCustomerPreferencesUseCase;
    private CalculateCustomerHealthScoreUseCase $calculateCustomerHealthScoreUseCase;

    public function __construct()
    {
        $this->customerRepo = new EloquentCustomerRepository();
        $this->getCustomerListUseCase = new GetCustomerListUseCase($this->customerRepo);
        $this->getCustomerProfileUseCase = new GetCustomerProfileUseCase($this->customerRepo);
        $this->updateCustomerPreferencesUseCase = new UpdateCustomerPreferencesUseCase($this->customerRepo);
        $this->calculateCustomerHealthScoreUseCase = new CalculateCustomerHealthScoreUseCase($this->customerRepo);
    }

    public function index(Request $request): JsonResponse
    {
        $customers = Customer::whereHas('user', fn($q) => $q->where('tenant_id', $request->attributes->get('tenant_id')))->with(['user', 'properties'])->get();
        return response()->json($customers);
    }

    public function show(Request $request, $id): JsonResponse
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

    public function getPreferences(Request $request, $id): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $profile = $this->getCustomerProfileUseCase->execute($id, $tenantId);
        if (!$profile) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json($profile['preferences']);
    }

    public function updatePreferences(Request $request, $id): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        try {
            $updated = $this->updateCustomerPreferencesUseCase->execute($id, $tenantId, $request->all());
            return response()->json($updated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }
}
