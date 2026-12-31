<?php

namespace App\Console\Commands;

use App\Models\InstagramConnection;
use App\Services\AiograpiService;
use Illuminate\Console\Command;

class CheckIgSessionsHealthCommand extends Command
{
    protected $signature = 'ig-sessions:check-health';

    protected $description = 'Check active Aiograpi Instagram sessions and auto-quarantine restricted/suspended/expired accounts';

    public function handle(AiograpiService $aiograpi): int
    {
        if (! InstagramConnection::tableReady()) {
            return self::SUCCESS;
        }

        $connections = InstagramConnection::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->get();

        $summary = $aiograpi->syncConnectionsHealth($connections);

        $this->info(sprintf(
            'Checked %d active IG sessions: healthy=%d, issues_found=%d (%s)',
            $summary['checked'],
            $summary['healthy'],
            $summary['issues_found'],
            $summary['issue_accounts'] !== [] ? implode(', ', $summary['issue_accounts']) : 'none',
        ));

        return self::SUCCESS;
    }
}
