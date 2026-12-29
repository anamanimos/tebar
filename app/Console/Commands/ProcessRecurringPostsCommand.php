<?php

namespace App\Console\Commands;

use App\Services\RecurringPostService;
use Illuminate\Console\Command;

class ProcessRecurringPostsCommand extends Command
{
    protected $signature = 'posts:process-recurring';

    protected $description = 'Eksekusi jadwal posting berulang yang sudah jatuh tempo (Status WA, Story IG, dll).';

    public function handle(RecurringPostService $service): int
    {
        $summary = $service->processDueSchedules();

        $this->info(sprintf(
            'Recurring posts processed=%d succeeded=%d failed=%d completed=%d',
            $summary['processed'],
            $summary['succeeded'],
            $summary['failed'],
            $summary['completed']
        ));

        return self::SUCCESS;
    }
}
