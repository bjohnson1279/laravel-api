<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\StripeService;

class AutoChargeRecurringContracts extends Command
{
    protected $signature = 'billing:auto-charge';
    protected $description = 'Auto-charge recurring contracts via Stripe';

    protected $stripeService;

    public function __construct(StripeService $stripeService)
    {
        parent::__construct();
        $this->stripeService = $stripeService;
    }

    public function handle()
    {
        $this->info('Running auto-charge recurring contracts...');
        // Fetch due contracts and charge
        // $this->stripeService->chargeCustomer(...)
    }
}
