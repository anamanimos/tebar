<?php

namespace App\Console\Commands;

use App\Services\IgDmAutomationService;
use Illuminate\Console\Command;

class ProcessIgDmAutomationCommand extends Command
{
    protected $signature = 'ig-dm:process';

    protected $description = 'Process scheduled Instagram DM automation campaigns safely with rate limits';

    public function handle(IgDmAutomationService $service): int
    {
        $summary = $service->processDueCampaigns();

        $this->info(sprintf(
            'Processed %d campaigns: sent=%d, skipped=%d, failed=%d, paused=%d',
            $summary['processed_campaigns'],
            $summary['sent'],
            $summary['skipped'],
            $summary['failed'],
            $summary['paused'],
        ));

        return self::SUCCESS;
    }
}
