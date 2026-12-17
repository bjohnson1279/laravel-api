<?php

namespace App\Infrastructure\CRM;

use App\Domain\CRM\Contracts\CustomerRepositoryInterface;
use App\Domain\CRM\Entities\Customer as DomainCustomer;
use App\Domain\CRM\Entities\Property as DomainProperty;
use App\Domain\CRM\ValueObjects\Address;
use App\Domain\CRM\ValueObjects\CommunicationPreferences;
use App\Domain\CRM\ValueObjects\EmailAddress;
use App\Domain\CRM\ValueObjects\HealthScore;
use App\Domain\CRM\ValueObjects\PhoneNumber;
use App\Models\Customer as EloquentCustomer;
use App\Models\CustomerHealthScore as EloquentCustomerHealthScore;
use App\Models\NotificationPreference as EloquentNotificationPreference;
use DateTimeImmutable;
use Exception;

class EloquentCustomerRepository implements CustomerRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?DomainCustomer
    {
        $query = EloquentCustomer::where('id', $id)->with([
            'user',
            'properties',
            'healthScore' => fn($q) => $q->orderBy('calculated_at', 'desc')
        ]);

        if ($tenantId) {
            $query->whereHas('user', fn($q) => $q->where('tenant_id', $tenantId));
        }

        $row = $query->first();
        if (!$row) {
            return null;
        }

        return $this->mapToDomain($row, $tenantId);
    }

    public function findAll(?string $tenantId = null): array
    {
        $query = EloquentCustomer::query()->with([
            'user',
            'properties',
            'healthScore' => fn($q) => $q->orderBy('calculated_at', 'desc')
        ]);

        if ($tenantId) {
            $query->whereHas('user', fn($q) => $q->where('tenant_id', $tenantId));
        }

        return $query->orderBy('created_at', 'desc')->get()->map(
            fn($row) => $this->mapToDomain($row, $tenantId)
        )->all();
    }

    public function save(DomainCustomer $customer): void
    {
        // 1. Update customer root
        EloquentCustomer::where('id', $customer->id)->update([
            'name' => $customer->getName()
        ]);

        // 2. Upsert communication preferences
        $prefs = $customer->getPreferences();
        // The model is fully guarded (SQL owns most writes), so fill it explicitly, as Express's upsert does.
        $preference = EloquentNotificationPreference::where('customer_id', $customer->id)->first()
            ?? (new EloquentNotificationPreference())->forceFill(['customer_id' => $customer->id]);
        $preference->forceFill([
            'sms_enabled' => $prefs->smsEnabled,
            'email_enabled' => $prefs->emailEnabled,
            'voice_enabled' => $prefs->voiceEnabled,
            'push_enabled' => $prefs->pushEnabled,
            'quiet_hours_start' => $prefs->quietHoursStart,
            'quiet_hours_end' => $prefs->quietHoursEnd,
            'opt_out_timestamp' => $prefs->optOutTimestamp ? $prefs->optOutTimestamp->format('Y-m-d H:i:s') : null,
        ])->save();

        // 3. Save health score if updated
        $healthScore = $customer->getHealthScore();
        if ($healthScore) {
            EloquentCustomerHealthScore::create([
                'customer_id' => $customer->id,
                'score' => $healthScore->score,
                'risk_level' => $healthScore->riskLevel,
                'factors' => json_encode($healthScore->factors),
                'calculated_at' => $healthScore->calculatedAt->format('Y-m-d H:i:s')
            ]);
        }
    }

    private function mapToDomain(EloquentCustomer $row, ?string $fallbackTenantId = null): DomainCustomer
    {
        $tenantId = $row->user?->tenant_id ?? $fallbackTenantId ?? '';

        $email = null;
        if (!empty($row->user?->email)) {
            try {
                $email = new EmailAddress($row->user->email);
            } catch (Exception) {
                // Ignore malformed email in legacy DB
            }
        }

        $phone = null;

        $properties = [];
        if ($row->properties) {
            foreach ($row->properties as $p) {
                try {
                    $properties[] = new DomainProperty(
                        (string)$p->id,
                        (string)$row->id,
                        new Address(
                            (string)($p->address ?? ''),
                            (string)($p->city ?? ''),
                            (string)($p->state ?? ''),
                            (string)($p->zip_code ?? '')
                        )
                    );
                } catch (Exception) {
                    // Ignore malformed addresses
                }
            }
        }

        // Notification preferences
        $prefRow = EloquentNotificationPreference::where('customer_id', $row->id)->first();
        $preferences = new CommunicationPreferences(
            smsEnabled: $prefRow ? (bool)$prefRow->sms_enabled : true,
            emailEnabled: $prefRow ? (bool)$prefRow->email_enabled : true,
            voiceEnabled: $prefRow ? (bool)$prefRow->voice_enabled : false,
            pushEnabled: $prefRow ? (bool)$prefRow->push_enabled : false,
            quietHoursStart: $prefRow?->quiet_hours_start,
            quietHoursEnd: $prefRow?->quiet_hours_end,
            optOutTimestamp: $prefRow?->opt_out_timestamp ? new DateTimeImmutable($prefRow->opt_out_timestamp) : null
        );

        // Health score
        $healthScore = null;
        $hsRow = $row->healthScore?->first();
        if ($hsRow) {
            $factors = is_array($hsRow->factors) ? $hsRow->factors : (json_decode($hsRow->factors ?? '{}', true) ?: []);
            $healthScore = new HealthScore(
                score: (int)$hsRow->score,
                factors: $factors,
                calculatedAt: $hsRow->calculated_at ? new DateTimeImmutable($hsRow->calculated_at) : null
            );
        }

        return new DomainCustomer(
            id: (string)$row->id,
            tenantId: $tenantId,
            name: (string)$row->name,
            userId: $row->user_id ? (string)$row->user_id : null,
            email: $email,
            phone: $phone,
            properties: $properties,
            preferences: $preferences,
            healthScore: $healthScore,
            createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
        );
    }
}
