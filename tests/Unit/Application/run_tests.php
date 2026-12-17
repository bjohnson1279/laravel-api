<?php

namespace Illuminate\Support {
    if (!class_exists(Str::class)) {
        class Str {
            public static function uuid(): string {
                return sprintf(
                    '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                    mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                    mt_rand(0, 0xffff),
                    mt_rand(0, 0x0fff) | 0x4000,
                    mt_rand(0, 0x3fff) | 0x8000,
                    mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
                );
            }

            public static function random(int $length = 8): string {
                return substr(bin2hex(random_bytes($length)), 0, $length);
            }
        }
    }
}

namespace Illuminate\Support\Facades {
    if (!class_exists(DB::class)) {
        class DB {
            public static function transaction(callable $callback): mixed { return $callback(); }
        }
    }
}

namespace App\Models {
    class FakeCollection {
        public function __construct(private array $items = []) {}
        public function count(): int { return count($this->items); }
        public function all(): array { return $this->items; }
        public function values(): self { return new self(array_values($this->items)); }
        public function map(callable $fn): self { return new self(array_map($fn, $this->items)); }
        public function filter(callable $fn): self { return new self(array_filter($this->items, $fn)); }
        public function sum(callable $fn): float {
            $sum = 0.0;
            foreach ($this->items as $item) {
                $sum += (float)$fn($item);
            }
            return $sum;
        }
        public function where(string $k, mixed $v): self { return $this; }
        public function orderBy(string $k, string $dir = 'asc'): self { return $this; }
        public function get(): self { return $this; }
    }

    if (!class_exists(Job::class)) {
        class Job {
            public static array $created = [];
            public static function create(array $attrs): object {
                $obj = (object) array_merge(['id' => 'job-' . (count(self::$created) + 1)], $attrs);
                self::$created[] = $obj;
                return $obj;
            }
        }
    }

    if (!class_exists(ServiceContract::class)) {
        class ServiceContract {
            public static array $seed = [];
            public static array $created = [];
            public static function where(string $col, mixed $val): FakeCollection {
                return new FakeCollection(self::$seed);
            }
            public static function create(array $attrs): object {
                $obj = (object) array_merge(['id' => 'contract-' . (count(self::$created) + 1)], $attrs);
                self::$created[] = $obj;
                return $obj;
            }
        }
    }

    if (!class_exists(Commission::class)) {
        class Commission {
            public static array $seed = [];
            public static function all(): FakeCollection {
                return new FakeCollection(self::$seed);
            }
        }
    }

    if (!class_exists(Invoice::class)) {
        class Invoice {
            public static array $seed = [];
            public static function all(): FakeCollection {
                return new FakeCollection(self::$seed);
            }
        }
    }

    if (!class_exists(Territory::class)) {
        class Territory {
            public static array $seed = [];
            public static function with(array $relations): FakeCollection {
                return new FakeCollection(self::$seed);
            }
        }
    }
}

namespace {
    spl_autoload_register(function ($class) {
        $prefix = 'App\\';
        $baseDir = __DIR__ . '/../../../app/';
        if (strncmp($prefix, $class, strlen($prefix)) === 0) {
            $relative = substr($class, strlen($prefix));
            $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
    });

    use App\Application\Billing\AcceptQuoteUseCase;
    use App\Application\Billing\GetFinancialReportUseCase;
    use App\Application\Billing\RecordPaymentUseCase;
    use App\Application\CRM\CalculateCustomerHealthScoreUseCase;
    use App\Application\CRM\GetCustomerListUseCase;
    use App\Application\CRM\GetCustomerProfileUseCase;
    use App\Application\CRM\UpdateCustomerPreferencesUseCase;
    use App\Application\Sales\GenerateAgreementUseCase;
    use App\Application\Sales\GetTerritoriesUseCase;
    use App\Application\Sales\SignAgreementUseCase;
    use App\Domain\Billing\Contracts\InvoiceRepositoryInterface;
    use App\Domain\Billing\Contracts\PaymentRepositoryInterface;
    use App\Domain\Billing\Contracts\QuoteRepositoryInterface;
    use App\Domain\Billing\Entities\Invoice;
    use App\Domain\Billing\Entities\Payment;
    use App\Domain\Billing\Entities\Quote;
    use App\Domain\Billing\ValueObjects\Money;
    use App\Domain\CRM\Contracts\CustomerRepositoryInterface;
    use App\Domain\CRM\Entities\Customer;
    use App\Domain\CRM\Entities\Property;
    use App\Domain\CRM\ValueObjects\Address;
    use App\Domain\CRM\ValueObjects\CommunicationPreferences;
    use App\Domain\CRM\ValueObjects\EmailAddress;
    use App\Domain\CRM\ValueObjects\PhoneNumber;
    use App\Domain\Sales\Contracts\ServiceAgreementRepositoryInterface;
    use App\Domain\Sales\Entities\ServiceAgreement;
    use App\Models\Commission as ModelCommission;
    use App\Models\FakeCollection;
    use App\Models\Invoice as ModelInvoice;
    use App\Models\Job as ModelJob;
    use App\Models\ServiceContract as ModelContract;
    use App\Models\Territory as ModelTerritory;

    $passed = 0;
    $failed = 0;

    function assertCondition(bool $cond, string $msg): void {
        global $passed, $failed;
        if ($cond) {
            $passed++;
            echo "  [PASS] $msg\n";
        } else {
            $failed++;
            echo "  [FAIL] $msg\n";
        }
    }

    echo "Running PHP Application Use Case Tests (All 10 Use Cases)...\n";

    // In-memory repositories
    $quoteRepo = new class implements QuoteRepositoryInterface {
        public array $store = [];
        public function findById(string $id, ?string $tenantId = null): ?Quote { return $this->store[$id] ?? null; }
        public function findAll(?string $tenantId = null, ?string $customerId = null): array { return array_values($this->store); }
        public function save(Quote $quote): void { $this->store[$quote->id] = $quote; }
    };

    $invoiceRepo = new class implements InvoiceRepositoryInterface {
        public array $store = [];
        public function findById(string $id, ?string $tenantId = null): ?Invoice { return $this->store[$id] ?? null; }
        public function findByJobId(string $jobId, ?string $tenantId = null): ?Invoice { return null; }
        public function findOutstanding(?string $tenantId = null): array { return array_values($this->store); }
        public function findAll(?string $tenantId = null, ?string $customerId = null): array { return array_values($this->store); }
        public function save(Invoice $invoice): void { $this->store[$invoice->id] = $invoice; }
    };

    $paymentRepo = new class implements PaymentRepositoryInterface {
        public array $store = [];
        public function save(Payment $payment): void { $this->store[$payment->id] = $payment; }
        public function findAll(?string $tenantId = null, ?string $customerId = null): array { return array_values($this->store); }
    };

    $customerRepo = new class implements CustomerRepositoryInterface {
        public array $store = [];
        public function findById(string $id, ?string $tenantId = null): ?Customer { return $this->store[$id] ?? null; }
        public function findAll(?string $tenantId = null): array { return array_values($this->store); }
        public function save(Customer $customer): void { $this->store[$customer->id] = $customer; }
    };

    $agreementRepo = new class implements ServiceAgreementRepositoryInterface {
        public array $store = [];
        public function findById(string $id, ?string $tenantId = null): ?ServiceAgreement { return $this->store[$id] ?? null; }
        public function findAll(?string $tenantId = null, ?string $customerId = null): array { return array_values($this->store); }
        public function save(ServiceAgreement $agreement): void { $this->store[$agreement->id] = $agreement; }
    };

    // 1. AcceptQuoteUseCase
    $quote = new Quote('q-1', 't-1', 'c-1', 'p-1', Money::fromDollars(250.0));
    $quoteRepo->save($quote);
    $acceptQuoteUC = new AcceptQuoteUseCase($quoteRepo);
    $res1 = $acceptQuoteUC->execute('q-1', 't-1');
    assertCondition($res1['quote']['status'] === 'accepted', "AcceptQuoteUseCase transitions quote to accepted");
    assertCondition($res1['job']->status === 'draft', "AcceptQuoteUseCase provisions draft Job");

    try {
        $acceptQuoteUC->execute('missing-quote', 't-1');
        assertCondition(false, "AcceptQuoteUseCase throws on missing quote");
    } catch (RuntimeException $e) {
        assertCondition(true, "AcceptQuoteUseCase throws on missing quote");
    }

    // 2. RecordPaymentUseCase
    $inv = new Invoice('inv-1', 't-1', 'c-1', 'j-1', Money::fromDollars(200.0));
    $invoiceRepo->save($inv);
    $recordPaymentUC = new RecordPaymentUseCase($invoiceRepo, $paymentRepo);
    $res2 = $recordPaymentUC->execute('c-1', 200.0, 'card', 'inv-1', 't-1');
    assertCondition($res2['status'] === 'completed', "RecordPaymentUseCase records completed payment");
    assertCondition($res2['invoice']['status'] === 'paid', "RecordPaymentUseCase marks invoice paid");
    assertCondition($res2['invoice']['remainingBalance'] === 0.0, "RecordPaymentUseCase remainingBalance is 0");

    // 3. GetFinancialReportUseCase
    ModelContract::$seed = [
        (object)['cadence' => 'monthly', 'recurring_amount' => 150.0],
        (object)['cadence' => 'quarterly', 'recurring_amount' => 300.0],
    ];
    ModelCommission::$seed = [
        (object)['amount' => 45.0],
    ];
    ModelInvoice::$seed = [];
    $getReportUC = new GetFinancialReportUseCase();
    $res3 = $getReportUC->execute();
    assertCondition($res3['mrr'] === 250.0, "GetFinancialReportUseCase computes MRR 250.0");
    assertCondition($res3['arr'] === 3000.0, "GetFinancialReportUseCase computes ARR 3000.0");
    assertCondition($res3['totalCommissions'] === 45.0, "GetFinancialReportUseCase sums commissions");
    assertCondition(count($res3['outstandingInvoices']) === 2, "GetFinancialReportUseCase falls back to mock outstanding invoices when empty");

    // 4-7. CRM Use Cases
    $prop = new Property('p-1', 'c-1', new Address('100 Oak St', 'Austin', 'TX', '78701'));
    $customer = new Customer(
        id: 'c-1',
        tenantId: 't-1',
        name: 'Alice Smith',
        userId: 'u-1',
        email: new EmailAddress('alice@example.com'),
        phone: new PhoneNumber('+15551234567'),
        properties: [$prop],
        preferences: new CommunicationPreferences(true, true, false, false)
    );
    $customerRepo->save($customer);

    $listUC = new GetCustomerListUseCase($customerRepo);
    $listRes = $listUC->execute('t-1');
    assertCondition(count($listRes) === 1 && $listRes[0]['propertyCount'] === 1, "GetCustomerListUseCase maps customer and properties");

    $calcHsUC = new CalculateCustomerHealthScoreUseCase($customerRepo);
    $hsRes = $calcHsUC->execute('c-1', 't-1', 0, true, true, 0.5);
    assertCondition($hsRes['score'] >= 80, "CalculateCustomerHealthScoreUseCase computes high health score");

    $updatePrefsUC = new UpdateCustomerPreferencesUseCase($customerRepo);
    $prefRes = $updatePrefsUC->execute('c-1', 't-1', ['smsEnabled' => false, 'emailEnabled' => false]);
    assertCondition($prefRes['smsEnabled'] === false && $prefRes['emailEnabled'] === false, "UpdateCustomerPreferencesUseCase updates preferences");
    assertCondition($prefRes['optOutTimestamp'] !== null, "UpdateCustomerPreferencesUseCase records optOutTimestamp on full opt-out");

    $profileUC = new GetCustomerProfileUseCase($customerRepo);
    $profRes = $profileUC->execute('c-1', 't-1');
    assertCondition($profRes !== null && $profRes['healthScore'] !== null, "GetCustomerProfileUseCase includes healthScore and preferences");
    assertCondition($profileUC->execute('missing', 't-1') === null, "GetCustomerProfileUseCase returns null when not found");

    // 8-10. Sales Use Cases
    $genAgUC = new GenerateAgreementUseCase($agreementRepo);
    $agreement = $genAgUC->execute('t-1', 'c-1', 'p-1', 'monthly', 125.0, '2026-06-01');
    assertCondition($agreement->getStatus() === 'draft', "GenerateAgreementUseCase creates draft agreement");

    $signAgUC = new SignAgreementUseCase($agreementRepo);
    $signRes = $signAgUC->execute($agreement->id, '<svg>sig</svg>', 'Alice Smith');
    assertCondition($signRes['status'] === 'signed', "SignAgreementUseCase transitions agreement to signed");
    assertCondition(!empty($signRes['contractId']), "SignAgreementUseCase provisions active ServiceContract and links contractId");

    ModelTerritory::$seed = [
        (object)[
            'id' => 'terr-1',
            'name' => 'North Zone',
            'description' => 'North Austin',
            'assigned_rep_id' => 'rep-1',
            'assignedRep' => (object)['id' => 'rep-1', 'email' => 'rep@example.com'],
            'color' => '#22c55e',
            'polygon_coordinates' => [['lat' => 30.0, 'lng' => -97.0]],
            'quota_target' => 10000.0,
            'is_active' => true,
            'canvassPins' => new FakeCollection([
                (object)['status' => 'PITCHED', 'is_do_not_knock' => false],
                (object)['status' => 'SOLD', 'is_do_not_knock' => false],
            ]),
            'doNotKnockRecords' => new FakeCollection([
                (object)['id' => 'dnk-1'],
            ]),
        ],
    ];
    $getTerrUC = new GetTerritoriesUseCase();
    $terrRes = $getTerrUC->execute('t-1');
    assertCondition(count($terrRes) === 1 && $terrRes[0]['name'] === 'North Zone', "GetTerritoriesUseCase returns mapped territory with stats");
    assertCondition($terrRes[0]['stats']['sold'] === 1, "GetTerritoriesUseCase calculates sold stat");

    // 11. Route & Controller Feature Parity Checks (Stripe Webhook + Purchase Orders)
    $apiRoutesContent = file_get_contents(__DIR__ . '/../../../routes/api.php');
    assertCondition(str_contains($apiRoutesContent, "'/webhooks/stripe'"), "routes/api.php mounts /webhooks/stripe");
    assertCondition(str_contains($apiRoutesContent, "'/inventory/purchase-orders'"), "routes/api.php mounts /inventory/purchase-orders");
    assertCondition(str_contains($apiRoutesContent, "'/playbooks/{path?}'"), "routes/api.php mounts /playbooks/{path?}");
    $playbookCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/CRM/Controllers/PlaybookController.php');
    assertCondition(str_contains($playbookCtrlContent, 'class PlaybookController extends CallbackController') && str_contains($playbookCtrlContent, 'SELECT playbook_api'), "PlaybookController extends CallbackController and invokes playbook_api");
    $recCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/CRM/Controllers/RecurringController.php');
    $profCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/CRM/Controllers/ProfitabilityController.php');
    $commCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/CRM/Controllers/CommercialController.php');
    assertCondition(str_contains($recCtrlContent, "'resolve'") && str_contains($profCtrlContent, "'GET:rollup'=>'rollup'") && str_contains($commCtrlContent, "'GET:summary'=>'summary'"), "Laravel Slice 2 actions (resolve, rollup, summary) registered across Recurring, Profitability, and Commercial controllers");
    $inspCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/CRM/Controllers/InspectionController.php');
    $devCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/CRM/Controllers/DeviceController.php');
    $catCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/CRM/Controllers/CatalogController.php');
    assertCondition(str_contains($inspCtrlContent, "'propose_treatment'") && str_contains($devCtrlContent, "'record_service'") && str_contains($catCtrlContent, "'GET:compliance-summary'=>'compliance_summary'"), "Laravel Slice 2 actions (propose_treatment, record_service, compliance_summary) registered across Inspection, Device, and Catalog controllers");
    $invCtrlContent = file_get_contents(__DIR__ . '/../../../app/Domains/Dispatch/Controllers/InventoryController.php');
    assertCondition(str_contains($invCtrlContent, 'function getPurchaseOrders') && str_contains($invCtrlContent, 'function createPurchaseOrder'), "InventoryController defines getPurchaseOrders and createPurchaseOrder");

    echo "\nSummary: $passed passed, $failed failed.\n";
    exit($failed > 0 ? 1 : 0);
}
