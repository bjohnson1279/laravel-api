<?php

namespace Tests\Feature;

use App\Domain\Billing\Entities\Invoice;
use App\Domain\Billing\Entities\Payment;
use App\Domain\Billing\ValueObjects\Money;
use App\Infrastructure\Billing\EloquentInvoiceRepository;
use App\Infrastructure\Billing\EloquentPaymentRepository;
use App\Infrastructure\Billing\EloquentQuoteRepository;
use Illuminate\Support\Facades\DB;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/** The billing repositories' list and lookup methods. */
class BillingRepositoriesTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const CUSTOMER = '50000000-0000-4000-8000-000000000001';
    private const OTHER = '50000000-0000-4000-8000-000000000002';
    private const JOB = '90000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('invoices', 'payments', 'quotes');
        DB::table('invoices')->insert([
            ['id' => 'a0000000-0000-4000-8000-000000000001', 'job_id' => self::JOB, 'status' => 'UNPAID', 'total_amount' => 100, 'created_at' => '2026-12-01 00:00:00'],
            ['id' => 'a0000000-0000-4000-8000-000000000002', 'job_id' => '90000000-0000-4000-8000-000000000002', 'status' => 'partially_paid', 'total_amount' => 50, 'created_at' => '2026-12-03 00:00:00'],
            ['id' => 'a0000000-0000-4000-8000-000000000003', 'job_id' => '90000000-0000-4000-8000-000000000003', 'status' => 'paid', 'total_amount' => 75, 'created_at' => '2026-12-02 00:00:00'],
        ]);
    }

    public function test_invoice_lookups(): void
    {
        $repo = new EloquentInvoiceRepository();
        $byJob = $repo->findByJobId(self::JOB, self::TENANT);
        $this->assertSame(['a0000000-0000-4000-8000-000000000001', 'unpaid', 100.0, self::TENANT], [$byJob->id, $byJob->getStatus()->value, $byJob->totalAmount->toDollars(), $byJob->tenantId]);
        $this->assertNull($repo->findByJobId('90000000-0000-4000-8000-00000000dead'));
        $this->assertNull($repo->findById('a0000000-0000-4000-8000-00000000dead'));

        $this->assertEqualsCanonicalizing(['a0000000-0000-4000-8000-000000000001', 'a0000000-0000-4000-8000-000000000002'], array_map(fn ($i) => $i->id, $repo->findOutstanding()));
        $this->assertSame(['a0000000-0000-4000-8000-000000000002', 'a0000000-0000-4000-8000-000000000003', 'a0000000-0000-4000-8000-000000000001'], array_map(fn ($i) => $i->id, $repo->findAll()), 'Newest first');
    }

    public function test_invoice_save_creates_with_the_domain_id(): void
    {
        $repo = new EloquentInvoiceRepository();
        $repo->save(new Invoice(id: 'a0000000-0000-4000-8000-000000000009', tenantId: self::TENANT, customerId: self::CUSTOMER, jobId: self::JOB, totalAmount: Money::fromDollars(20)));
        $this->assertSame(20.0, $repo->findById('a0000000-0000-4000-8000-000000000009')->totalAmount->toDollars());
    }

    public function test_payments_list_by_customer(): void
    {
        $repo = new EloquentPaymentRepository();
        foreach ([[self::CUSTOMER, 10, 'p1'], [self::CUSTOMER, 15, 'p2'], [self::OTHER, 99, 'p3']] as $i => [$customer, $amount, $tx]) {
            $repo->save(new Payment(id: "b0000000-0000-4000-8000-00000000000$i", tenantId: self::TENANT, customerId: $customer, amount: Money::fromDollars($amount),
                method: 'CARD', status: 'completed', invoiceId: $i === 0 ? 'a0000000-0000-4000-8000-000000000001' : null, externalTransactionId: $tx));
        }
        $mine = $repo->findAll(self::TENANT, self::CUSTOMER);
        $this->assertEqualsCanonicalizing([10.0, 15.0], array_map(fn ($p) => $p->amount->toDollars(), $mine));
        $first = array_values(array_filter($mine, fn ($p) => $p->externalTransactionId === 'p1'))[0];
        $this->assertSame(['b0000000-0000-4000-8000-000000000000', 'a0000000-0000-4000-8000-000000000001', self::TENANT], [$first->id, $first->invoiceId, $first->tenantId]);
        $this->assertCount(3, $repo->findAll());
        $this->assertSame(10.0, (new EloquentInvoiceRepository())->findById('a0000000-0000-4000-8000-000000000001')->getPaidAmount()->toDollars(), 'Completed payments count toward the invoice');
    }

    public function test_quotes_list_by_customer(): void
    {
        DB::table('quotes')->insert([
            ['id' => 'c0000000-0000-4000-8000-000000000001', 'customer_id' => self::CUSTOMER, 'property_id' => '60000000-0000-4000-8000-000000000001', 'total_amount' => 240, 'status' => 'draft'],
            ['id' => 'c0000000-0000-4000-8000-000000000002', 'customer_id' => self::OTHER, 'property_id' => '60000000-0000-4000-8000-000000000002', 'total_amount' => 90, 'status' => 'sent'],
        ]);
        $repo = new EloquentQuoteRepository();
        $mine = $repo->findAll(self::TENANT, self::CUSTOMER);
        $this->assertSame([['c0000000-0000-4000-8000-000000000001', 240.0, self::TENANT]], array_map(fn ($q) => [$q->id, $q->totalAmount->toDollars(), $q->tenantId], $mine));
        $this->assertCount(2, $repo->findAll());
    }
}
