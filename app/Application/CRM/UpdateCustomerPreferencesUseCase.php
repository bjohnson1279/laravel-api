<?php

namespace App\Application\CRM;

use App\Domain\CRM\Contracts\CustomerRepositoryInterface;
use App\Domain\CRM\ValueObjects\CommunicationPreferences;
use InvalidArgumentException;

class UpdateCustomerPreferencesUseCase
{
    private CustomerRepositoryInterface $customerRepo;

    public function __construct(CustomerRepositoryInterface $customerRepo)
    {
        $this->customerRepo = $customerRepo;
    }

    public function execute(string $customerId, ?string $tenantId, array $data): array
    {
        $customer = $this->customerRepo->findById($customerId, $tenantId);
        if (!$customer) {
            throw new InvalidArgumentException("Customer with ID '{$customerId}' not found.");
        }

        $currentPrefs = $customer->getPreferences();
        $newPrefs = new CommunicationPreferences(
            smsEnabled: array_key_exists('smsEnabled', $data) ? (bool)$data['smsEnabled'] : $currentPrefs->smsEnabled,
            emailEnabled: array_key_exists('emailEnabled', $data) ? (bool)$data['emailEnabled'] : $currentPrefs->emailEnabled,
            voiceEnabled: array_key_exists('voiceEnabled', $data) ? (bool)$data['voiceEnabled'] : $currentPrefs->voiceEnabled,
            pushEnabled: array_key_exists('pushEnabled', $data) ? (bool)$data['pushEnabled'] : $currentPrefs->pushEnabled,
            quietHoursStart: $data['quietHoursStart'] ?? $currentPrefs->quietHoursStart,
            quietHoursEnd: $data['quietHoursEnd'] ?? $currentPrefs->quietHoursEnd,
            optOutTimestamp: $currentPrefs->optOutTimestamp
        );

        // Domain invariant enforced inside Customer aggregate root
        $event = $customer->updatePreferences($newPrefs);
        $this->customerRepo->save($customer);

        $savedPrefs = $customer->getPreferences();
        return [
            'customerId' => $customer->id,
            'smsEnabled' => $savedPrefs->smsEnabled,
            'emailEnabled' => $savedPrefs->emailEnabled,
            'voiceEnabled' => $savedPrefs->voiceEnabled,
            'pushEnabled' => $savedPrefs->pushEnabled,
            'quietHoursStart' => $savedPrefs->quietHoursStart,
            'quietHoursEnd' => $savedPrefs->quietHoursEnd,
            'optOutTimestamp' => $savedPrefs->optOutTimestamp?->format('Y-m-d H:i:s'),
        ];
    }
}
