<?php

namespace App\Domain\Billing\Enums;

enum PaymentMethod: string
{
    case CREDIT_CARD = 'CREDIT_CARD';
    case CASH = 'CASH';
    case CHECK = 'CHECK';
    case ACH = 'ACH';
}
