<?php

namespace App\Domain\Billing\Enums;

enum BillingCadence: string
{
    case ONE_TIME = 'ONE_TIME';
    case MONTHLY = 'MONTHLY';
    case BI_MONTHLY = 'BI_MONTHLY';
    case QUARTERLY = 'QUARTERLY';
    case SEMI_ANNUALLY = 'SEMI_ANNUALLY';
    case ANNUALLY = 'ANNUALLY';

    public function monthlyMultiplier(): float
    {
        return match ($this) {
            self::MONTHLY => 1.0,
            self::BI_MONTHLY => 0.5,
            self::QUARTERLY => 1.0 / 3.0,
            self::SEMI_ANNUALLY => 1.0 / 6.0,
            self::ANNUALLY => 1.0 / 12.0,
            self::ONE_TIME => 0.0,
        };
    }
}
