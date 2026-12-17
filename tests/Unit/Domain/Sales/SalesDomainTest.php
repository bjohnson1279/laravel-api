<?php

namespace Tests\Unit\Domain\Sales;

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\Entities\SalesCampaign;
use App\Domain\Sales\Entities\ServiceAgreement;
use App\Domain\Sales\Entities\Territory;
use App\Domain\Sales\Events\AgreementCancelledEvent;
use App\Domain\Sales\Events\AgreementSignedEvent;
use App\Domain\Sales\Services\TerritoryPerformanceCalculator;
use App\Domain\Sales\ValueObjects\AgreementSignature;
use App\Domain\Sales\ValueObjects\GeoCoordinate;
use App\Domain\Sales\ValueObjects\TerritoryPolygon;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SalesDomainTest extends TestCase
{
    private function agreement(string $status = 'draft'): ServiceAgreement
    {
        return new ServiceAgreement('a1', 't1', 'c1', 'p1', 'MONTHLY', Money::fromDollars(49.99), new DateTimeImmutable('2026-01-01'), $status);
    }

    private function square(): TerritoryPolygon
    {
        return new TerritoryPolygon([[0, 0], ['lat' => 0, 'lng' => 10], new GeoCoordinate(10, 10), [10, 0]]);
    }

    public function test_agreement_lifecycle_draft_sent_signed_cancelled(): void
    {
        $agreement = $this->agreement();
        $agreement->send();
        $this->assertSame('sent', $agreement->getStatus());

        $signed = $agreement->sign('<svg/>', '  Pat  ');
        $this->assertInstanceOf(AgreementSignedEvent::class, $signed);
        $this->assertSame(['signed', 'Pat', 'a1', 'c1', 4999, 'MONTHLY'], [$agreement->getStatus(), $agreement->getSignature()->signerName, $signed->agreementId, $signed->customerId, $signed->recurringAmount->amountInCents, $signed->cadence]);

        $agreement->setPdfUrl(' https://x/a.pdf ');
        $agreement->linkContract('k1');
        $this->assertSame(['https://x/a.pdf', 'k1'], [$agreement->getPdfUrl(), $agreement->getContractId()]);

        $cancelled = $agreement->cancel('moved');
        $this->assertInstanceOf(AgreementCancelledEvent::class, $cancelled);
        $this->assertSame(['cancelled', 'moved'], [$agreement->getStatus(), $cancelled->reason]);
        $this->assertCount(2, $agreement->getDomainEvents());
        $agreement->clearDomainEvents();
        $this->assertSame([], $agreement->getDomainEvents());
    }

    public static function illegalTransitions(): array
    {
        return [
            'send twice' => ['sent', fn (ServiceAgreement $a) => $a->send(), RuntimeException::class],
            'sign twice' => ['signed', fn (ServiceAgreement $a) => $a->sign('<svg/>'), RuntimeException::class],
            'sign cancelled' => ['cancelled', fn (ServiceAgreement $a) => $a->sign('<svg/>'), RuntimeException::class],
            'cancel twice' => ['cancelled', fn (ServiceAgreement $a) => $a->cancel(), RuntimeException::class],
            'empty signature' => ['draft', fn (ServiceAgreement $a) => $a->sign('  '), InvalidArgumentException::class],
            'empty pdf url' => ['draft', fn (ServiceAgreement $a) => $a->setPdfUrl(' '), InvalidArgumentException::class],
            'empty contract' => ['draft', fn (ServiceAgreement $a) => $a->linkContract(''), InvalidArgumentException::class],
        ];
    }

    #[DataProvider('illegalTransitions')]
    public function test_agreement_rejects_illegal_transitions(string $status, \Closure $action, string $exception): void
    {
        $this->expectException($exception);
        $action($this->agreement($status));
    }

    public function test_agreement_requires_every_identifier(): void
    {
        $args = ['a1', 't1', 'c1', 'p1', 'MONTHLY'];
        for ($i = 0; $i < 5; $i++) {
            $bad = $args;
            $bad[$i] = '';
            try {
                new ServiceAgreement(...[...$bad, Money::zero(), new DateTimeImmutable()]);
                $this->fail("Argument $i should be required");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_campaign_status_budget_and_validation(): void
    {
        $campaign = new SalesCampaign('k1', 't1', ' Spring ', Money::fromDollars(500), new DateTimeImmutable('2026-03-01'), new DateTimeImmutable('2026-05-31'));
        $this->assertSame(['Spring', 'draft', 50000, '2026-03-01', '2026-05-31'], [$campaign->getName(), $campaign->getStatus(), $campaign->getBudget()->amountInCents,
            $campaign->getStartDate()->format('Y-m-d'), $campaign->getEndDate()->format('Y-m-d')]);
        $campaign->activate();
        $this->assertSame('active', $campaign->getStatus());
        $campaign->pause();
        $this->assertSame('paused', $campaign->getStatus());
        $campaign->complete();
        $this->assertSame('completed', $campaign->getStatus());
        $campaign->updateBudget(null);
        $this->assertNull($campaign->getBudget());

        foreach ([['', 't1', 'x'], ['k1', '', 'x'], ['k1', 't1', ' ']] as $args) {
            try {
                new SalesCampaign(...$args);
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new SalesCampaign('k1', 't1', 'Backwards', null, new DateTimeImmutable('2026-05-01'), new DateTimeImmutable('2026-04-01'));
    }

    public function test_territory_entity_updates(): void
    {
        $territory = new Territory('tr1', 't1', ' North ', $this->square(), ' Uptown ', 'rep1');
        $this->assertSame(['North', 'Uptown', 'rep1', '#3b82f6', 0, true], [$territory->getName(), $territory->getDescription(), $territory->getAssignedRepId(),
            $territory->getColor(), $territory->getQuotaTarget()->amountInCents, $territory->isActive()]);

        $territory->updateName('North 2');
        $territory->updateDescription(null);
        $territory->assignRep(null);
        $territory->updateColor(' #ff0000 ');
        $territory->updateQuotaTarget(Money::fromDollars(1000));
        $territory->updatePolygon($polygon = $this->square());
        $territory->deactivate();
        $this->assertSame(['North 2', null, null, '#ff0000', 100000, false, $polygon], [$territory->getName(), $territory->getDescription(), $territory->getAssignedRepId(),
            $territory->getColor(), $territory->getQuotaTarget()->amountInCents, $territory->isActive(), $territory->getPolygon()]);
        $territory->activate();
        $this->assertTrue($territory->isActive());

        foreach ([fn () => $territory->updateName(' '), fn () => $territory->updateColor(''), fn () => new Territory('', 't1', 'x', $this->square()),
            fn () => new Territory('tr', '', 'x', $this->square()), fn () => new Territory('tr', 't1', ' ', $this->square())] as $bad) {
            try {
                $bad();
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_polygon_contains_points_and_validates_coordinates(): void
    {
        $square = $this->square();
        $this->assertTrue($square->containsPoint(new GeoCoordinate(5, 5)));
        $this->assertFalse($square->containsPoint(new GeoCoordinate(15, 5)));
        $this->assertTrue((new GeoCoordinate(1.0, 2.0))->equals(new GeoCoordinate(1.00000001, 2.0)));
        $this->assertSame('(1.5, -2.5)', (string) new GeoCoordinate(1.5, -2.5));

        foreach ([fn () => new TerritoryPolygon([[0, 0], [1, 1]]), fn () => new TerritoryPolygon([[0, 0], [1, 1], 'nope']),
            fn () => new GeoCoordinate(91, 0), fn () => new GeoCoordinate(0, -181)] as $bad) {
            try {
                $bad();
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_signature_and_event_timestamps(): void
    {
        $at = new DateTimeImmutable('2026-02-01');
        $signature = new AgreementSignature(' <svg/> ', null, $at);
        $this->assertSame(['<svg/>', null, $at], [$signature->signatureSvg, $signature->signerName, $signature->signedAt]);
        $this->assertSame($at, (new AgreementCancelledEvent('a', 't', null, $at))->occurredAt);
    }

    public function test_performance_calculator(): void
    {
        $stats = TerritoryPerformanceCalculator::calculate(20, 8, 4, 5, 3, 1, Money::fromDollars(1000), Money::fromDollars(750));
        $this->assertSame(['totalPins' => 20, 'pitched' => 8, 'sold' => 4, 'notHome' => 5, 'notInterested' => 3, 'dnkCount' => 1,
            'conversionRate' => 50, 'penetrationRate' => 20, 'quotaAttainmentRate' => 75], $stats);

        $empty = TerritoryPerformanceCalculator::calculate(-1, 0, -2, 0, 0, -3, Money::zero(), Money::fromDollars(10));
        $this->assertSame([0, 0, 0, 0, 0], [$empty['totalPins'], $empty['sold'], $empty['conversionRate'], $empty['penetrationRate'], $empty['quotaAttainmentRate']]);
    }
}
