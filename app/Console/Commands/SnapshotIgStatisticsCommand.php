<?php

namespace App\Console\Commands;

use App\Services\IgStatisticsService;
use Illuminate\Console\Command;

class SnapshotIgStatisticsCommand extends Command
{
    protected $signature = 'ig-statistics:snapshot';

    protected $description = 'Ambil snapshot statistik harian (followers, post, insights) untuk akun Instagram Aiograpi aktif';

    public function handle(IgStatisticsService $service): int
    {
        $summary = $service->snapshotAllActiveConnections();

        $this->info(sprintf(
            'Processed %d IG connections: ok=%d, skipped=%d, failed=%d',
            $summary['processed'],
            $summary['ok'],
            $summary['skipped'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
