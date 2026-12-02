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

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\Entities\SalesCampaign;
use App\Domain\Sales\Entities\ServiceAgreement;
use App\Domain\Sales\Entities\Territory;
use App\Domain\Sales\Services\TerritoryPerformanceCalculator;
use App\Domain\Sales\ValueObjects\AgreementSignature;
use App\Domain\Sales\ValueObjects\GeoCoordinate;
use App\Domain\Sales\ValueObjects\TerritoryPolygon;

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

echo "Running PHP Sales Domain Tests...\n";

// 1. GeoCoordinate
$coord = new GeoCoordinate(40.7608, -111.8910);
assertCondition($coord->lat === 40.7608, "GeoCoordinate lat matches");
assertCondition($coord->lng === -111.8910, "GeoCoordinate lng matches");
assertCondition((string)$coord === '(40.7608, -111.891)', "GeoCoordinate string cast matches");

try {
    new GeoCoordinate(95.0, 0);
    assertCondition(false, "Out of bounds lat should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Out of bounds lat throws InvalidArgumentException");
}

try {
    new GeoCoordinate(0, -190.0);
    assertCondition(false, "Out of bounds lng should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Out of bounds lng throws InvalidArgumentException");
}

$c1 = new GeoCoordinate(40.7608, -111.8910);
$c2 = new GeoCoordinate(40.7608, -111.8910);
$c3 = new GeoCoordinate(40.7609, -111.8910);
assertCondition($c1->equals($c2), "GeoCoordinate equality check");
assertCondition(!$c1->equals($c3), "GeoCoordinate inequality check");

// 2. TerritoryPolygon
$poly = new TerritoryPolygon([[0, 0], [0, 10], [10, 10], [10, 0]]);
assertCondition(count($poly->coordinates) === 4, "TerritoryPolygon has 4 coordinates");
assertCondition($poly->containsPoint(new GeoCoordinate(5, 5)) === true, "Point inside polygon");
assertCondition($poly->containsPoint(new GeoCoordinate(15, 15)) === false, "Point outside polygon");

try {
    new TerritoryPolygon([[0, 0], [1, 1]]);
    assertCondition(false, "Fewer than 3 coordinates should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Fewer than 3 coordinates throws InvalidArgumentException");
}

// 3. ServiceAgreement
$agreement = new ServiceAgreement(
    'agree-1',
    'tenant-1',
    'cust-1',
    'prop-1',
    'monthly',
    Money::fromDollars(150.0),
    new DateTimeImmutable('2026-11-01')
);
assertCondition($agreement->getStatus() === 'draft', "Agreement starts in draft");
assertCondition($agreement->getSignature() === null, "Agreement signature initially null");
assertCondition(count($agreement->getDomainEvents()) === 0, "No domain events initially");

$agreement->send();
assertCondition($agreement->getStatus() === 'sent', "Agreement transitions to sent");

$event = $agreement->sign('<svg>sig</svg>', 'Jane Customer');
assertCondition($agreement->getStatus() === 'signed', "Agreement transitions to signed");
assertCondition($agreement->getSignature()?->signerName === 'Jane Customer', "Signer name recorded");
assertCondition($event->agreementId === 'agree-1', "Event agreementId matches");
assertCondition($event->recurringAmount->toDollars() === 150.0, "Event amount matches");
assertCondition(count($agreement->getDomainEvents()) === 1, "Domain event recorded");

try {
    $agreement->sign('<svg>double</svg>');
    assertCondition(false, "Double sign should throw");
} catch (RuntimeException $e) {
    assertCondition(true, "Double sign throws RuntimeException");
}

$cancelledAg = new ServiceAgreement(
    'agree-2',
    'tenant-1',
    'cust-1',
    'prop-1',
    'monthly',
    Money::fromDollars(100.0),
    new DateTimeImmutable('2026-11-01')
);
$cancelEvent = $cancelledAg->cancel('Price objection');
assertCondition($cancelledAg->getStatus() === 'cancelled', "Agreement transitions to cancelled");
assertCondition($cancelEvent->reason === 'Price objection', "Cancel event reason recorded");

try {
    $cancelledAg->sign('<svg>cancelled</svg>');
    assertCondition(false, "Signing cancelled agreement should throw");
} catch (RuntimeException $e) {
    assertCondition(true, "Signing cancelled agreement throws RuntimeException");
}

// 4. Territory
$terrPoly = new TerritoryPolygon([[40, -111], [40, -112], [41, -112]]);
$territory = new Territory(
    'terr-1',
    't1',
    'Downtown Salt Lake',
    $terrPoly,
    'Main central zone',
    null,
    '#3b82f6',
    Money::fromDollars(50000.0)
);
assertCondition($territory->getName() === 'Downtown Salt Lake', "Territory name matches");
assertCondition($territory->isActive() === true, "Territory active by default");
assertCondition($territory->getQuotaTarget()->toDollars() === 50000.0, "Territory quota matches");

$territory->assignRep('rep-123');
assertCondition($territory->getAssignedRepId() === 'rep-123', "Assigned rep updated");

$territory->deactivate();
assertCondition($territory->isActive() === false, "Territory deactivated");

try {
    new Territory('t1', 't1', '', $terrPoly);
    assertCondition(false, "Empty territory name should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Empty territory name throws InvalidArgumentException");
}

// 5. SalesCampaign
$campaign = new SalesCampaign(
    'c1',
    't1',
    'Spring Launch',
    Money::fromDollars(10000.0),
    new DateTimeImmutable('2026-04-01'),
    new DateTimeImmutable('2026-05-01')
);
assertCondition($campaign->getStatus() === 'draft', "Campaign starts in draft");
$campaign->activate();
assertCondition($campaign->getStatus() === 'active', "Campaign activated");
$campaign->pause();
assertCondition($campaign->getStatus() === 'paused', "Campaign paused");
$campaign->complete();
assertCondition($campaign->getStatus() === 'completed', "Campaign completed");

try {
    new SalesCampaign(
        'c2',
        't1',
        'Bad Dates',
        Money::fromDollars(500.0),
        new DateTimeImmutable('2026-05-01'),
        new DateTimeImmutable('2026-04-01')
    );
    assertCondition(false, "End date preceding start date should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "End date preceding start date throws InvalidArgumentException");
}

// 6. TerritoryPerformanceCalculator
$metrics = TerritoryPerformanceCalculator::calculate(
    200,
    80,
    20,
    70,
    30,
    15,
    Money::fromDollars(10000.0),
    Money::fromDollars(7500.0)
);
assertCondition($metrics['conversionRate'] === 25, "Conversion rate 25%");
assertCondition($metrics['penetrationRate'] === 10, "Penetration rate 10%");
assertCondition($metrics['quotaAttainmentRate'] === 75, "Quota attainment 75%");

$zeroMetrics = TerritoryPerformanceCalculator::calculate(0, 0, 0, 0, 0, 0);
assertCondition($zeroMetrics['conversionRate'] === 0, "Zero conversion rate 0%");
assertCondition($zeroMetrics['penetrationRate'] === 0, "Zero penetration rate 0%");
assertCondition($zeroMetrics['quotaAttainmentRate'] === 0, "Zero quota attainment rate 0%");

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
