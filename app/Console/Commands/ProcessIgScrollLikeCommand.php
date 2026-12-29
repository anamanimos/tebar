<?php

namespace App\Console\Commands;

use App\Services\IgAutomationService;
use Illuminate\Console\Command;

class ProcessIgScrollLikeCommand extends Command
{
    protected $signature = 'ig-scroll-like:process';

    protected $description = 'Process scheduled Instagram Scroll & Auto-Like rules with hourly limits, random delays, and active hours';

    public function handle(IgAutomationService $service): int
    {
        $summary = $service->processDueScrollLikeRules();

        $this->info(sprintf(
            'Processed %d scroll-like rules: liked=%d, skipped=%d, failed=%d',
            $summary['processed'],
            $summary['liked'],
            $summary['skipped'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
