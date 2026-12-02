<?php

namespace Tests\Unit\Domain\Billing;

use App\Domain\Billing\Entities\Invoice;
use App\Domain\Billing\Entities\Quote;
use App\Domain\Billing\Enums\BillingCadence;
use App\Domain\Billing\Enums\InvoiceStatus;
use App\Domain\Billing\Enums\QuoteStatus;
use App\Domain\Billing\Services\RecurringRevenueCalculator;
use App\Domain\Billing\ValueObjects\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class BillingDomainTest extends TestCase
{
    public function testMoneyValueObjectCreationAndArithmetic(): void
    {
        $m1 = Money::fromDollars(100.50);
        $this->assertSame(10050, $m1->amountInCents);
        $this->assertSame(100.50, $m1->toDollars());
        $this->assertSame('USD', $m1->currency);

        $m2 = Money::fromCents(2500);
        $this->assertSame(2500, $m2->amountInCents);
        $this->assertSame(25.0, $m2->toDollars());

        $sum = $m1->add(Money::fromDollars(49.50));
        $this->assertSame(15000, $sum->amountInCents);
        $this->assertSame(150.0, $sum->toDollars());

        $diff = $m1->subtract(Money::fromDollars(50.50));
        $this->assertSame(5000, $diff->amountInCents);
        $this->assertSame(50.0, $diff->toDollars());

        $mult = $m1->multiply(2);
        $this->assertSame(20100, $mult->amountInCents);
        $this->assertSame(201.0, $mult->toDollars());

        $this->assertTrue($m1->isGreaterThan($m2));
        $this->assertFalse($m2->isGreaterThan($m1));
        $this->assertTrue($m2->isLessThanOrEqual($m1));
    }

    public function testMoneyThrowsOnCurrencyMismatch(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $usd = Money::fromDollars(10, 'USD');
        $eur = Money::fromDollars(10, 'EUR');
        $usd->add($eur);
    }

    public function testCadenceMultipliers(): void
    {
        $this->assertSame(1.0, BillingCadence::MONTHLY->monthlyMultiplier());
        $this->assertSame(0.5, BillingCadence::BI_MONTHLY->monthlyMultiplier());
        $this->assertEqualsWithDelta(1.0 / 3.0, BillingCadence::QUARTERLY->monthlyMultiplier(), 0.0001);
        $this->assertEqualsWithDelta(1.0 / 6.0, BillingCadence::SEMI_ANNUALLY->monthlyMultiplier(), 0.0001);
        $this->assertEqualsWithDelta(1.0 / 12.0, BillingCadence::ANNUALLY->monthlyMultiplier(), 0.0001);
        $this->assertSame(0.0, BillingCadence::ONE_TIME->monthlyMultiplier());
    }

    public function testQuoteAggregateLifecycle(): void
    {
        $quote = new Quote(
            id: 'quote-1',
            tenantId: 'tenant-1',
            customerId: 'customer-1',
            propertyId: 'property-1',
            totalAmount: Money::fromDollars(300.0)
        );

        $this->assertSame(QuoteStatus::Draft, $quote->getStatus());

        $event = $quote->accept();
        $this->assertSame(QuoteStatus::Accepted, $quote->getStatus());
        $this->assertNotNull($quote->getAcceptedAt());
        $this->assertSame('quote-1', $event->quoteId);
        $this->assertSame(300.0, $event->totalAmount->toDollars());

        // Invariant: cannot accept again
        $this->expectException(RuntimeException::class);
        $quote->accept();
    }

    public function testQuoteCannotAcceptIfRejected(): void
    {
        $quote = new Quote(
            id: 'quote-2',
            tenantId: 'tenant-1',
            customerId: 'customer-1',
            propertyId: 'property-1',
            totalAmount: Money::fromDollars(100.0)
        );
        $quote->reject();
        $this->assertSame(QuoteStatus::Rejected, $quote->getStatus());

        $this->expectException(RuntimeException::class);
        $quote->accept();
    }

    public function testInvoicePaymentInvariants(): void
    {
        $invoice = new Invoice(
            id: 'inv-1',
            tenantId: 'tenant-1',
            customerId: 'customer-1',
            jobId: 'job-1',
            totalAmount: Money::fromDollars(200.0)
        );

        $this->assertSame(InvoiceStatus::Unpaid, $invoice->getStatus());
        $this->assertSame(200.0, $invoice->getRemainingBalance()->toDollars());

        // Partial payment of $75
        $event1 = $invoice->applyPayment(Money::fromDollars(75.0));
        $this->assertNull($event1);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->getStatus());
        $this->assertSame(75.0, $invoice->getPaidAmount()->toDollars());
        $this->assertSame(125.0, $invoice->getRemainingBalance()->toDollars());

        // Full payment of remaining $125
        $event2 = $invoice->applyPayment(Money::fromDollars(125.0));
        $this->assertNotNull($event2);
        $this->assertSame(InvoiceStatus::Paid, $invoice->getStatus());
        $this->assertSame(0.0, $invoice->getRemainingBalance()->toDollars());
    }

    public function testInvoiceRejectsOverpayment(): void
    {
        $invoice = new Invoice(
            id: 'inv-2',
            tenantId: 'tenant-1',
            customerId: 'customer-1',
            jobId: 'job-1',
            totalAmount: Money::fromDollars(100.0)
        );

        $this->expectException(RuntimeException::class);
        $invoice->applyPayment(Money::fromDollars(150.0));
    }

    public function testInvoiceVoidingInvariants(): void
    {
        $invoice = new Invoice(
            id: 'inv-3',
            tenantId: 'tenant-1',
            customerId: 'customer-1',
            jobId: 'job-1',
            totalAmount: Money::fromDollars(100.0)
        );

        $invoice->void();
        $this->assertSame(InvoiceStatus::Void, $invoice->getStatus());

        $this->expectException(RuntimeException::class);
        $invoice->applyPayment(Money::fromDollars(50.0));
    }

    public function testRecurringRevenueCalculator(): void
    {
        $contracts = [
            ['cadence' => BillingCadence::MONTHLY, 'recurringAmount' => Money::fromDollars(100.0)],
            ['cadence' => BillingCadence::QUARTERLY, 'recurringAmount' => Money::fromDollars(300.0)],
            ['cadence' => BillingCadence::SEMI_ANNUALLY, 'recurringAmount' => Money::fromDollars(600.0)],
            ['cadence' => BillingCadence::ANNUALLY, 'recurringAmount' => Money::fromDollars(1200.0)],
            ['cadence' => BillingCadence::BI_MONTHLY, 'recurringAmount' => Money::fromDollars(200.0)],
            ['cadence' => BillingCadence::ONE_TIME, 'recurringAmount' => Money::fromDollars(500.0)],
        ];

        $report = RecurringRevenueCalculator::calculate($contracts);
        $this->assertSame(6, $report['activeContractsCount']);
        $this->assertSame(500.0, $report['mrr']->toDollars());
        $this->assertSame(6000.0, $report['arr']->toDollars());
    }
}
