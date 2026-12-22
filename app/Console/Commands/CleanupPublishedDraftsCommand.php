<?php

namespace App\Console\Commands;

use App\Models\LocalDraft;
use App\Models\Setting;
use App\Models\Workspace;
use App\Services\BulkAiService;
use App\Services\TebarPostService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class CleanupPublishedDraftsCommand extends Command
{
    protected $signature = 'tebar:cleanup-published-drafts {--dry-run : Tampilkan draft yang memenuhi syarat tanpa menghapusnya}';

    protected $description = 'Hapus draft bulk lokal yang seluruh itemnya sudah berstatus published atau sudah ada di Tebar API';

    public function __construct(
        private readonly TebarPostService $postService,
        private readonly BulkAiService $bulkAi,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! LocalDraft::tableReady()) {
            $this->info('Tabel local_drafts belum tersedia.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $workspaceCache = Schema::hasTable('workspaces')
            ? Workspace::query()->get()->keyBy('id')
            : collect();
        $tebarPostsCache = [];

        $checked = 0;
        $deleted = 0;

        foreach (LocalDraft::query()->where('kind', 'bulk')->orderBy('id')->get() as $draft) {
            $checked++;
            $payload = is_array($draft->payload) ? $draft->payload : [];
            $items = is_array($payload['batch_items'] ?? null) ? $payload['batch_items'] : [];
            if ($items === []) {
                continue;
            }

            $allLocallyPublished = true;
            foreach ($items as $item) {
                if (! is_array($item) || ($item['status'] ?? '') !== 'published') {
                    $allLocallyPublished = false;
                    break;
                }
            }

            $matchedCount = 0;
            $totalItems = count($items);
            if ($allLocallyPublished) {
                $matchedCount = $totalItems;
            } else {
                $profileId = (string) ($draft->profile_id ?? '');
                $tebarPosts = $this->resolveTebarPostsForDraft($draft, $profileId, $workspaceCache, $tebarPostsCache);

                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    if (($item['status'] ?? '') === 'published') {
                        $matchedCount++;
                        continue;
                    }
                    if ($this->itemMatchesAnyTebarPost($item, $tebarPosts)) {
                        $matchedCount++;
                    }
                }
            }

            if ($matchedCount < $totalItems) {
                $this->line("[KEEP] Draft #{$draft->id} ({$draft->title}): {$matchedCount}/{$totalItems} item selesai.");
                continue;
            }

            $deleted++;
            if ($dryRun) {
                $this->line("[DRY-RUN DELETE] Draft #{$draft->id} ({$draft->title}): {$matchedCount}/{$totalItems} item sudah di Tebar.");
                continue;
            }

            $draft->delete();
            $this->info("[DELETED] Draft #{$draft->id} ({$draft->title}): {$matchedCount}/{$totalItems} item sudah di Tebar.");
        }

        $this->info("Selesai memeriksa {$checked} draft bulk; ".($dryRun ? 'kandidat dihapus' : 'dihapus').": {$deleted}.");

        return self::SUCCESS;
    }

    /**
     * @param  \Illuminate\Support\Collection<string, Workspace>  $workspaceCache
     * @param  array<string, array<int, array<string, mixed>>>  $tebarPostsCache
     * @return array<int, array<string, mixed>>
     */
    private function resolveTebarPostsForDraft(
        LocalDraft $draft,
        string $profileId,
        $workspaceCache,
        array &$tebarPostsCache,
    ): array {
        $workspace = $profileId !== '' ? $workspaceCache->get($profileId) : null;
        $ownerId = $workspace?->owner_id ?? $draft->user_id;
        $apiKey = '';

        if (Schema::hasTable('settings')) {
            if ($ownerId) {
                $apiKey = trim((string) Setting::getValue('tebar.api_key', '', (int) $ownerId));
            }
            if ($apiKey === '' && $draft->user_id) {
                $apiKey = trim((string) Setting::getValue('tebar.api_key', '', (int) $draft->user_id));
            }
            if ($apiKey === '') {
                $apiKey = trim((string) Setting::getValue('tebar.api_key', '', null));
            }
        }
        if ($apiKey === '') {
            $apiKey = trim((string) config('services.tebar.api_key', ''));
        }

        if ($apiKey === '') {
            return [];
        }

        $cacheKey = $apiKey.'|'.$profileId;
        if (! array_key_exists($cacheKey, $tebarPostsCache)) {
            $res = $this->postService->listPosts($apiKey, $profileId !== '' ? $profileId : null, true);
            $tebarPostsCache[$cacheKey] = is_array($res['posts'] ?? null) ? $res['posts'] : [];
        }

        return $tebarPostsCache[$cacheKey];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, array<string, mixed>>  $tebarPosts
     */
    private function itemMatchesAnyTebarPost(array $item, array $tebarPosts): bool
    {
        if ($tebarPosts === []) {
            return false;
        }

        $rawCaption = trim((string) ($item['caption'] ?? ''));
        if ($rawCaption !== '' && $this->bulkAi->looksLikeLeakedJson($rawCaption)) {
            $platform = strtolower((string) ($item['account']['platform'] ?? 'instagram'));
            $rawCaption = $this->bulkAi->cleanLeakedJsonCaption($rawCaption, $platform);
        }

        $normCaption = $this->normalizeText($rawCaption);
        $captionPrefix = mb_strlen($normCaption) >= 35 ? mb_substr($normCaption, 0, 50) : $normCaption;
        $keyword = $this->normalizeText((string) ($item['variables']['keyword'] ?? ''));

        foreach ($tebarPosts as $post) {
            if (! is_array($post)) {
                continue;
            }
            $postContent = $this->normalizeText((string) ($post['content'] ?? ''));
            if ($postContent === '') {
                continue;
            }
            if ($captionPrefix !== '' && str_contains($postContent, $captionPrefix)) {
                return true;
            }
            if ($keyword !== '' && mb_strlen($keyword) >= 6 && str_contains($postContent, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeText(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));

        return mb_strtolower(is_string($collapsed) ? $collapsed : trim($value));
    }
}
