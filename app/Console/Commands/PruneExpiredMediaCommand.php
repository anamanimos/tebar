<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Services\MediaRetentionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PruneExpiredMediaCommand extends Command
{
    protected $signature = 'tebar:prune-expired-media {--dry-run : Tampilkan gambar yang melewati batas waktu tanpa menghapusnya}';

    protected $description = 'Hapus otomatis gambar di galeri/storage yang sudah melewati jadwal retensi setelah terupload';

    public function __construct(
        private readonly MediaRetentionService $retentionService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! Schema::hasTable('media_assets') || ! Schema::hasColumn('media_assets', 'delete_after_at')) {
            $this->info('Kolom retensi media belum tersedia.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $expired = MediaAsset::query()
                ->whereNotNull('delete_after_at')
                ->where('delete_after_at', '<=', now())
                ->orderBy('delete_after_at')
                ->get(['id', 'original_name', 'renamed_name', 'retention_policy', 'delete_after_at']);

            foreach ($expired as $asset) {
                $name = $asset->renamed_name ?: ($asset->original_name ?: '#'.$asset->id);
                $this->line("[DRY-RUN DELETE] Media #{$asset->id} ({$name}) — kebijakan {$asset->retention_policy}, jatuh tempo {$asset->delete_after_at}");
            }

            $this->info('Kandidat gambar kadaluarsa: '.$expired->count().'.');

            return self::SUCCESS;
        }

        $totalDeleted = 0;
        do {
            $batchDeleted = $this->retentionService->pruneExpired(200);
            $totalDeleted += $batchDeleted;
        } while ($batchDeleted === 200);

        $this->info("Gambar kadaluarsa berhasil dihapus: {$totalDeleted}.");

        return self::SUCCESS;
    }
}
