<?php

namespace App\Console\Commands;

use App\Services\IgAutomationService;
use Illuminate\Console\Command;

class ProcessIgGrowthAutomationsCommand extends Command
{
    protected $signature = 'ig-growth:process';

    protected $description = 'Process AI-filtered Instagram Auto-Follow, Auto-Like, and automatic Target Group replenishment rules';

    public function handle(IgAutomationService $service): int
    {
        $summary = $service->processDueAutoGrowthRules();

        $this->info(sprintf(
            'Processed %d auto-growth rules: discovered=%d, followed=%d, liked=%d, skipped=%d, failed=%d',
            $summary['processed'],
            $summary['discovered'],
            $summary['followed'],
            $summary['liked'],
            $summary['skipped'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
