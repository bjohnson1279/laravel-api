<?php

namespace Tests\Unit\Domain\CRM;

use App\Domain\CRM\Entities\Customer;
use App\Domain\CRM\Entities\Property;
use App\Domain\CRM\Events\CustomerPreferencesUpdatedEvent;
use App\Domain\CRM\Services\CustomerHealthScoreCalculator;
use App\Domain\CRM\ValueObjects\Address;
use App\Domain\CRM\ValueObjects\CommunicationPreferences;
use App\Domain\CRM\ValueObjects\EmailAddress;
use App\Domain\CRM\ValueObjects\HealthScore;
use App\Domain\CRM\ValueObjects\PhoneNumber;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CrmDomainTest extends TestCase
{
    public function test_customer_holds_its_details_and_trims_the_name(): void
    {
        $email = new EmailAddress(' Pat@Example.COM ');
        $phone = new PhoneNumber('(801) 555-0100');
        $created = new DateTimeImmutable('2026-01-01');
        $customer = new Customer('c1', 't1', '  Pat  ', 'u1', $email, $phone, ['k' => new Property('p1', 'c1', new Address('1 Main'))], null, null, $created);

        $this->assertSame(['Pat', 'u1', 'pat@example.com', '8015550100', $created], [$customer->getName(), $customer->userId, (string) $customer->getEmail(), (string) $customer->getPhone(), $customer->createdAt]);
        $this->assertSame(['p1'], array_map(fn ($p) => $p->id, $customer->getProperties()));
        $this->assertTrue($customer->getPreferences()->smsEnabled);
        $this->assertNull($customer->getHealthScore());

        $customer->updateName(' Patricia ');
        $this->assertSame('Patricia', $customer->getName());
        $this->expectException(InvalidArgumentException::class);
        $customer->updateName('   ');
    }

    public function test_customer_requires_a_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Customer('c1', 't1', ' ');
    }

    public function test_preferences_update_records_an_event(): void
    {
        $customer = new Customer('c1', 't1', 'Pat');
        $event = $customer->updatePreferences(new CommunicationPreferences(false, true));
        $this->assertInstanceOf(CustomerPreferencesUpdatedEvent::class, $event);
        $this->assertSame(['c1', 't1', false], [$event->customerId, $event->tenantId, $event->preferences->smsEnabled]);
        $this->assertSame([$event], $customer->getDomainEvents());
        $customer->clearDomainEvents();
        $this->assertSame([], $customer->getDomainEvents());
    }

    public function test_properties_cannot_be_linked_twice_and_scores_can_be_assigned(): void
    {
        $customer = new Customer('c1', 't1', 'Pat');
        $customer->addProperty(new Property('p1', 'c1', new Address('1 Main')));
        $customer->assignHealthScore(new HealthScore(80));
        $this->assertSame('low', $customer->getHealthScore()->riskLevel);
        $this->expectException(InvalidArgumentException::class);
        $customer->addProperty(new Property('p1', 'c1', new Address('2 Main')));
    }

    public static function addresses(): array
    {
        return [
            'full' => [['1 Main', 'Lehi', 'UT', '84043'], '1 Main, Lehi, UT 84043'],
            'state only' => [['1 Main', 'Lehi', 'UT', ''], '1 Main, Lehi, UT'],
            'zip only' => [['1 Main', '', '', '84043'], '1 Main, 84043'],
            'street only' => [['1 Main'], '1 Main'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_address_formats(array $parts, string $expected): void
    {
        $this->assertSame($expected, (string) new Address(...$parts));
    }

    public function test_address_equality_ignores_case_and_requires_a_street(): void
    {
        $this->assertTrue((new Address('1 MAIN', 'lehi', 'ut', '84043', ' us '))->equals(new Address('1 main', 'Lehi', 'UT', '84043')));
        $this->assertFalse((new Address('1 Main', 'Lehi', 'UT', '84043'))->equals(new Address('1 Main', 'Lehi', 'UT', '84045')));
        $this->expectException(InvalidArgumentException::class);
        new Address('  ');
    }

    public function test_communication_preferences_track_full_opt_out(): void
    {
        $defaults = new CommunicationPreferences();
        $this->assertFalse($defaults->isFullyOptedOut());
        $this->assertNull($defaults->optOutTimestamp);

        $out = $defaults->withUpdatedChannels(false, false, true, true);
        $this->assertTrue($out->isFullyOptedOut());
        $this->assertInstanceOf(DateTimeImmutable::class, $out->optOutTimestamp);
        $this->assertSame([true, true], [$out->voiceEnabled, $out->pushEnabled]);

        $at = new DateTimeImmutable('2026-01-01');
        $this->assertSame($at, (new CommunicationPreferences(false, false, false, false, '21:00', '08:00', $at))->optOutTimestamp);
        $back = $out->withUpdatedChannels(email: true);
        $this->assertFalse($back->isFullyOptedOut());
        $this->assertNull($back->optOutTimestamp);
    }

    public function test_email_and_phone_validation_and_equality(): void
    {
        $this->assertTrue((new EmailAddress('A@B.co'))->equals(new EmailAddress('a@b.co')));
        $this->assertTrue((new PhoneNumber('+1 801-555-0100'))->equals(new PhoneNumber('+18015550100')));
        foreach ([fn () => new EmailAddress(' '), fn () => new EmailAddress('not-an-email'), fn () => new PhoneNumber(''), fn () => new PhoneNumber('555-0100')] as $bad) {
            try {
                $bad();
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public static function healthScores(): array
    {
        return [[-5, 0, 'high'], [39, 39, 'high'], [40, 40, 'medium'], [70, 70, 'medium'], [71, 71, 'low'], [150, 100, 'low']];
    }

    #[DataProvider('healthScores')]
    public function test_health_score_clamps_and_classifies(int $raw, int $score, string $risk): void
    {
        $health = new HealthScore($raw);
        $this->assertSame([$score, $risk, $risk === 'high'], [$health->score, $health->riskLevel, $health->isHighRisk()]);
        $this->assertTrue($health->equals(new HealthScore($score)));
    }

    public static function calculatorCases(): array
    {
        // unpaid, active contract, recent contact, months since last job => score, factor keys
        return [
            'healthy' => [0, true, true, 2.0, 100, ['activeContract', 'recentContact']],
            'unpaid capped at 45' => [5, true, false, 1.0, 55, ['unpaidInvoices', 'activeContract']],
            'no contract, lapsed a year' => [0, false, false, 13.0, 50, ['activeContract', 'serviceInactivity']],
            'six months lapsed' => [1, true, false, 7.0, 70, ['unpaidInvoices', 'activeContract', 'serviceInactivity']],
            'never serviced' => [0, false, true, null, 80, ['activeContract', 'serviceInactivity', 'recentContact']],
        ];
    }

    #[DataProvider('calculatorCases')]
    public function test_health_score_calculator(int $unpaid, bool $contract, bool $contact, ?float $months, int $score, array $factors): void
    {
        $health = CustomerHealthScoreCalculator::calculate($unpaid, $contract, $contact, $months);
        $this->assertSame($score, $health->score);
        $this->assertSame($factors, array_keys($health->factors));
    }
}
