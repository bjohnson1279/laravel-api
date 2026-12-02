<?php

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/../../../../app/';
    if (strncmp($prefix, $class, strlen($prefix)) === 0) {
        $relative = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
});

use App\Domain\Billing\Entities\Invoice;
use App\Domain\Billing\Entities\Quote;
use App\Domain\Billing\Enums\BillingCadence;
use App\Domain\Billing\Enums\InvoiceStatus;
use App\Domain\Billing\Enums\QuoteStatus;
use App\Domain\Billing\Services\RecurringRevenueCalculator;
use App\Domain\Billing\ValueObjects\Money;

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

echo "Running PHP Billing Domain Tests...\n";

// 1. Money
$m1 = Money::fromDollars(100.50);
assertCondition($m1->amountInCents === 10050, "Money amountInCents 10050");
assertCondition($m1->toDollars() === 100.50, "Money toDollars 100.50");
assertCondition($m1->currency === 'USD', "Money currency USD");

$m2 = Money::fromCents(2500);
$sum = $m1->add(Money::fromDollars(49.50));
assertCondition($sum->amountInCents === 15000, "Money add 15000");

$diff = $m1->subtract(Money::fromDollars(50.50));
assertCondition($diff->amountInCents === 5000, "Money subtract 5000");

$mult = $m1->multiply(2);
assertCondition($mult->amountInCents === 20100, "Money multiply 20100");
assertCondition($m1->isGreaterThan($m2), "m1 > m2");

// 2. Cadence
assertCondition(BillingCadence::MONTHLY->monthlyMultiplier() === 1.0, "Cadence monthly multiplier 1.0");
assertCondition(BillingCadence::BI_MONTHLY->monthlyMultiplier() === 0.5, "Cadence bi-monthly multiplier 0.5");
assertCondition(abs(BillingCadence::QUARTERLY->monthlyMultiplier() - (1/3)) < 0.0001, "Cadence quarterly multiplier 1/3");

// 3. Quote
$quote = new Quote('quote-1', 'tenant-1', 'customer-1', 'property-1', Money::fromDollars(300.0));
assertCondition($quote->getStatus() === QuoteStatus::Draft, "Quote starts in Draft");
$event = $quote->accept();
assertCondition($quote->getStatus() === QuoteStatus::Accepted, "Quote transitions to Accepted");
assertCondition($event->quoteId === 'quote-1', "Event quoteId matches");
assertCondition($event->totalAmount->toDollars() === 300.0, "Event amount matches");

try {
    $quote->accept();
    assertCondition(false, "Double accept should throw");
} catch (RuntimeException $e) {
    assertCondition(true, "Double accept throws correctly");
}

// 4. Invoice
$invoice = new Invoice('inv-1', 'tenant-1', 'customer-1', 'job-1', Money::fromDollars(200.0));
assertCondition($invoice->getStatus() === InvoiceStatus::Unpaid, "Invoice starts in Unpaid");
assertCondition($invoice->getRemainingBalance()->toDollars() === 200.0, "Initial remaining balance 200.0");

$event1 = $invoice->applyPayment(Money::fromDollars(75.0));
assertCondition($event1 === null, "Partial payment returns null event");
assertCondition($invoice->getStatus() === InvoiceStatus::PartiallyPaid, "Invoice transitions to PartiallyPaid");
assertCondition($invoice->getRemainingBalance()->toDollars() === 125.0, "Remaining balance after partial payment 125.0");

try {
    $invoice->applyPayment(Money::fromDollars(150.0));
    assertCondition(false, "Overpayment should throw");
} catch (RuntimeException $e) {
    assertCondition(true, "Overpayment throws correctly");
}

$event2 = $invoice->applyPayment(Money::fromDollars(125.0));
assertCondition($event2 !== null, "Full payment returns InvoicePaidEvent");
assertCondition($invoice->getStatus() === InvoiceStatus::Paid, "Invoice transitions to Paid");
assertCondition($invoice->getRemainingBalance()->toDollars() === 0.0, "Remaining balance 0.0");

// 5. Revenue Calculator
$contracts = [
    ['cadence' => BillingCadence::MONTHLY, 'recurringAmount' => Money::fromDollars(100.0)],
    ['cadence' => BillingCadence::QUARTERLY, 'recurringAmount' => Money::fromDollars(300.0)],
    ['cadence' => BillingCadence::SEMI_ANNUALLY, 'recurringAmount' => Money::fromDollars(600.0)],
    ['cadence' => BillingCadence::ANNUALLY, 'recurringAmount' => Money::fromDollars(1200.0)],
    ['cadence' => BillingCadence::BI_MONTHLY, 'recurringAmount' => Money::fromDollars(200.0)],
    ['cadence' => BillingCadence::ONE_TIME, 'recurringAmount' => Money::fromDollars(500.0)],
];
$report = RecurringRevenueCalculator::calculate($contracts);
assertCondition($report['activeContractsCount'] === 6, "Active contracts count 6");
assertCondition($report['mrr']->toDollars() === 500.0, "Calculated MRR 500.0");
assertCondition($report['arr']->toDollars() === 6000.0, "Calculated ARR 6000.0");

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
