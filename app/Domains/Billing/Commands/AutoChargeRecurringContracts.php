<?php

namespace App\Domains\Billing\Commands;

use Illuminate\Console\Command;
use App\Domains\Billing\Services\StripeService;

class AutoChargeRecurringContracts extends Command
{
    protected $signature = 'billing:auto-charge';
    protected $description = 'Auto-charge recurring contracts via Stripe';

    // StripeService is resolved in handle(), not the constructor: registered
    // commands are built on every artisan call, and StripeService throws
    // without STRIPE_SECRET, which would break artisan entirely.
    public function handle(StripeService $stripeService)
    {
        $this->info('Running auto-charge recurring contracts...');
        // Fetch due contracts and charge
        // $stripeService->chargeCustomer(...)
    }
}
