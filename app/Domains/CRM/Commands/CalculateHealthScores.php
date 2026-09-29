<?php

namespace App\Domains\CRM\Commands;

use Illuminate\Console\Command;
use App\Domains\CRM\Services\HealthScoreService;

class CalculateHealthScores extends Command
{
    protected $signature = 'health-scores:calculate';
    protected $description = 'Calculate health scores for all customers';

    public function handle(HealthScoreService $service)
    {
        $this->info('Starting nightly health score calculation...');
        try {
            $service->calculateForAllCustomers();
            $this->info('Completed nightly health score calculation.');
        } catch (\Exception $e) {
            $this->error('Error calculating health scores: ' . $e->getMessage());
        }
    }
}
