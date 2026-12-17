<?php

namespace Tests\Feature;

use App\Domains\Billing\Controllers\FinanceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/** FinanceController and the billing application layer over the Eloquent repositories. */
class FinanceControllerTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const CUSTOMER = '50000000-0000-4000-8000-000000000001';
    private const PROPERTY = '60000000-0000-4000-8000-000000000001';
    private const JOB = '90000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('quotes', 'invoices', 'payments', 'jobs', 'customers', 'erp_sync_logs', 'service_contracts', 'commissions');
        DB::table('customers')->insert(['id' => self::CUSTOMER, 'user_id' => 'u1', 'name' => 'Pat']);
        DB::table('jobs')->insert(['id' => self::JOB, 'tenant_id' => self::TENANT, 'customer_id' => self::CUSTOMER, 'property_id' => self::PROPERTY, 'status' => 'completed']);
    }

    private function request(string $method = 'GET', array $data = []): Request
    {
        $request = Request::create('/api/v1/finance', $method, $data);
        $request->attributes->set('tenant_id', self::TENANT);
        return $request;
    }

    private function httpStatus(callable $call): int
    {
        try {
            $call();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HTTP exception');
    }

    public function test_quotes_are_created_listed_and_accepted_into_a_job(): void
    {
        $finance = new FinanceController();
        $quote = $finance->createQuote($this->request('POST', ['customer_id' => self::CUSTOMER, 'property_id' => self::PROPERTY, 'total_amount' => 240]))->getData(true);
        $this->assertSame('draft', $quote['status']);
        $this->assertCount(1, $finance->getQuotes()->getData(true));

        $accepted = $finance->acceptQuote($this->request('PATCH'), $quote['id'])->getData(true);
        $this->assertSame('accepted', $accepted['status']);
        $job = DB::table('jobs')->where('id', '!=', self::JOB)->sole();
        $this->assertSame([self::TENANT, self::CUSTOMER, self::PROPERTY, 'draft'], [$job->tenant_id, $job->customer_id, $job->property_id, $job->status]);

        $this->assertSame(404, $this->httpStatus(fn () => $finance->acceptQuote($this->request('PATCH'), $quote['id'])), 'Accepting twice is refused');
        $this->assertSame(404, $this->httpStatus(fn () => $finance->acceptQuote($this->request('PATCH'), 'missing')));

        $this->expectException(ValidationException::class);
        $finance->createQuote($this->request('POST', ['customer_id' => 'nope']));
    }

    public function test_invoices_mark_the_job_invoiced_and_can_be_marked_paid(): void
    {
        $finance = new FinanceController();
        $invoice = $finance->createInvoice($this->request('POST', ['jobId' => self::JOB, 'totalAmount' => 100]));
        $this->assertSame(201, $invoice->getStatusCode());
        $this->assertSame('invoiced', DB::table('jobs')->where('id', self::JOB)->value('status'));

        $listed = $finance->getInvoices()->getData(true);
        $this->assertSame('Pat', $listed[0]['job']['customer']['name']);

        $paid = $finance->markInvoicePaid($invoice->getData(true)['id'])->getData(true);
        $this->assertSame(['paid', 'Pat'], [$paid['status'], $paid['job']['customer']['name']]);
    }

    public function test_payments_accumulate_until_the_invoice_is_paid(): void
    {
        DB::table('invoices')->insert(['id' => 'a0000000-0000-4000-8000-000000000001', 'job_id' => self::JOB, 'status' => 'unpaid', 'total_amount' => 100]);
        $finance = new FinanceController();
        $pay = fn ($amount) => $finance->recordPayment($this->request('POST', ['invoice_id' => 'a0000000-0000-4000-8000-000000000001', 'customer_id' => self::CUSTOMER, 'amount' => $amount, 'method' => 'CASH']));

        $first = $pay(60);
        $this->assertSame([201, 'completed'], [$first->getStatusCode(), $first->getData(true)['status']]);
        $this->assertSame('partially_paid', DB::table('invoices')->value('status'));

        $pay(40);
        $this->assertSame('paid', DB::table('invoices')->value('status'));
        $this->assertSame(2, DB::table('payments')->count());

        $this->assertSame(400, $this->httpStatus(fn () => $pay(1)), 'A paid invoice takes no more payments');
        $this->assertSame(400, $this->httpStatus(fn () => $finance->recordPayment($this->request('POST', ['invoice_id' => 'a0000000-0000-4000-8000-00000000dead', 'customer_id' => self::CUSTOMER, 'amount' => 5, 'method' => 'CASH']))));
    }

    public function test_payment_without_an_invoice(): void
    {
        $payment = (new FinanceController())->recordPayment($this->request('POST', ['customer_id' => self::CUSTOMER, 'amount' => 25.5, 'method' => 'CHECK']))->getData(true);
        $this->assertSame([null, 'CHECK'], [$payment['invoice_id'], $payment['method']]);
        $this->assertStringStartsWith('mock_tx_', $payment['external_transaction_id']);
    }

    public function test_erp_sync_is_logged(): void
    {
        $log = (new FinanceController())->triggerErpSync($this->request('POST', ['provider' => 'QUICKBOOKS', 'resource_type' => 'invoice', 'resource_id' => self::JOB]))->getData(true);
        $this->assertSame(['QUICKBOOKS', 'success'], [$log['provider'], $log['status']]);
        $this->assertSame(1, DB::table('erp_sync_logs')->count());
    }

    public function test_financial_report_totals_recurring_revenue_and_outstanding_invoices(): void
    {
        DB::table('service_contracts')->insert([
            ['id' => 'k1', 'tenant_id' => self::TENANT, 'customer_id' => self::CUSTOMER, 'property_id' => self::PROPERTY, 'cadence' => 'MONTHLY', 'start_date' => '2026-01-01', 'recurring_amount' => 50, 'status' => 'active'],
            ['id' => 'k2', 'tenant_id' => self::TENANT, 'customer_id' => self::CUSTOMER, 'property_id' => self::PROPERTY, 'cadence' => 'QUARTERLY', 'start_date' => '2026-01-01', 'recurring_amount' => 90, 'status' => 'active'],
            ['id' => 'k3', 'tenant_id' => self::TENANT, 'customer_id' => self::CUSTOMER, 'property_id' => self::PROPERTY, 'cadence' => 'MONTHLY', 'start_date' => '2026-01-01', 'recurring_amount' => 999, 'status' => 'cancelled'],
        ]);
        DB::table('commissions')->insert([['id' => 'm1', 'tenant_id' => self::TENANT, 'sales_rep_id' => 'r', 'type' => 'NEW_SALE', 'amount' => 25], ['id' => 'm2', 'tenant_id' => self::TENANT, 'sales_rep_id' => 'r', 'type' => 'NEW_SALE', 'amount' => 10.5]]);

        $finance = new FinanceController();
        $empty = $finance->getFinancialReport()->getData(true);
        $this->assertSame([80.0, 960.0, 2, 35.5], [(float) $empty['mrr'], (float) $empty['arr'], $empty['activeContractsCount'], (float) $empty['totalCommissions']]);
        // With no unpaid invoices every backend returns two placeholder rows (shared behavior, see the PR notes).
        $this->assertSame(['mock-1', 'mock-2'], array_column($empty['outstandingInvoices'], 'id'));

        DB::table('invoices')->insert([['id' => 'i1', 'job_id' => self::JOB, 'status' => 'UNPAID', 'total_amount' => 10], ['id' => 'i2', 'job_id' => self::JOB, 'status' => 'paid', 'total_amount' => 10]]);
        $this->assertSame(['i1'], array_column($finance->getFinancialReport()->getData(true)['outstandingInvoices'], 'id'));
    }
}
