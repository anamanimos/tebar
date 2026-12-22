<?php

namespace App\Console\Commands;

use App\Models\LocalDraft;
use App\Models\Setting;
use App\Models\Workspace;
use App\Services\BulkAiService;
use App\Services\TebarApiClient;
use App\Services\TebarPostService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class FixJsonCaptionsCommand extends Command
{
    protected $signature = 'tebar:fix-json-captions {--dry-run : Tampilkan item bermasalah tanpa menyimpan perubahan}';

    protected $description = 'Bersihkan caption yang mengandung JSON mentah pada draft lokal dan post terjadwal di Tebar API';

    public function __construct(
        private readonly BulkAiService $bulkAi,
        private readonly TebarApiClient $client,
        private readonly TebarPostService $postService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $draftsUpdated = 0;
        $draftItemsFixed = 0;

        if (LocalDraft::tableReady()) {
            foreach (LocalDraft::query()->get() as $draft) {
                $payload = is_array($draft->payload) ? $draft->payload : [];
                $changed = false;

                if (! empty($payload['batch_items']) && is_array($payload['batch_items'])) {
                    foreach ($payload['batch_items'] as $idx => $item) {
                        if (! is_array($item) || empty($item['caption'])) {
                            continue;
                        }
                        $cap = (string) $item['caption'];
                        if (! $this->bulkAi->looksLikeLeakedJson($cap)) {
                            continue;
                        }
                        $platform = strtolower((string) ($item['account']['platform'] ?? 'instagram'));
                        $cleaned = $this->bulkAi->cleanLeakedJsonCaption($cap, $platform);
                        if ($cleaned !== '' && $cleaned !== $cap) {
                            $payload['batch_items'][$idx]['caption'] = $cleaned;
                            $changed = true;
                            $draftItemsFixed++;
                        }
                    }
                }

                if (! empty($payload['master_content']) && is_string($payload['master_content']) && $this->bulkAi->looksLikeLeakedJson($payload['master_content'])) {
                    $cleaned = $this->bulkAi->cleanLeakedJsonCaption($payload['master_content']);
                    if ($cleaned !== '' && $cleaned !== $payload['master_content']) {
                        $payload['master_content'] = $cleaned;
                        $changed = true;
                        $draftItemsFixed++;
                    }
                }

                if ($changed) {
                    $draftsUpdated++;
                    if (! $dryRun) {
                        $draft->update(['payload' => $payload]);
                    }
                }
            }
        }

        $apiKeys = [];
        if (Schema::hasTable('settings')) {
            foreach (Setting::query()->where('key', 'tebar.api_key')->get(['value']) as $row) {
                $k = trim((string) $row->value);
                if ($k !== '') {
                    $apiKeys[$k] = true;
                }
            }
        }
        $envKey = trim((string) config('services.tebar.api_key', ''));
        if ($envKey !== '') {
            $apiKeys[$envKey] = true;
        }

        $postsFixed = 0;
        $postsFailed = 0;
        $checkedPosts = [];

        foreach (array_keys($apiKeys) as $apiKey) {
            $profilesRes = $this->client->request('GET', '/profiles', $apiKey);
            $profileIds = [];
            if ($profilesRes['ok'] ?? false) {
                foreach ((array) ($profilesRes['body']['data'] ?? []) as $prof) {
                    if (is_array($prof) && ! empty($prof['id'])) {
                        $profileIds[] = (string) $prof['id'];
                    }
                }
            }
            if ($profileIds === [] && Schema::hasTable('workspaces')) {
                $profileIds = Workspace::query()->pluck('id')->map(fn ($id) => (string) $id)->all();
            }
            if ($profileIds === []) {
                $profileIds = [''];
            }

            foreach (array_values(array_unique($profileIds)) as $profileId) {
                $listRes = $this->postService->listPosts($apiKey, $profileId, true);
                if (! ($listRes['ok'] ?? true) && ($listRes['source'] ?? '') === 'live_error') {
                    continue;
                }

                foreach ((array) ($listRes['posts'] ?? []) as $row) {
                    if (! empty($row['is_published'])) {
                        continue;
                    }
                    $postId = (string) ($row['post_id'] ?? '');
                    $content = (string) ($row['content'] ?? '');
                    if ($postId === '' || isset($checkedPosts[$postId]) || ! $this->bulkAi->looksLikeLeakedJson($content)) {
                        continue;
                    }
                    $checkedPosts[$postId] = true;

                    $platform = strtolower((string) ($row['platform'] ?? 'instagram'));
                    $cleaned = $this->bulkAi->cleanLeakedJsonCaption($content, $platform);
                    if ($cleaned === '' || $cleaned === $content || $this->bulkAi->looksLikeLeakedJson($cleaned)) {
                        $postsFailed++;
                        $this->warn("Post {$postId}: gagal mengekstrak caption bersih.");
                        continue;
                    }

                    if ($dryRun) {
                        $postsFixed++;
                        $this->line("[DRY-RUN] Post {$postId}: ".mb_substr($cleaned, 0, 80).'...');
                        continue;
                    }

                    $upd = $this->postService->updatePost($postId, ['content' => $cleaned], $apiKey, $profileId);
                    if ($upd['ok'] ?? false) {
                        $postsFixed++;
                        $this->line("[FIXED] Post {$postId}");
                    } else {
                        $postsFailed++;
                        $this->warn("[FAILED] Post {$postId}: ".($upd['error']['message'] ?? 'unknown'));
                    }
                }
            }
        }

        if (! $dryRun) {
            Cache::flush();
        }

        $this->info("Drafts diperbaiki: {$draftsUpdated} draft ({$draftItemsFixed} item). Tebar posts diperbaiki: {$postsFixed}, gagal: {$postsFailed}.");

        return $postsFailed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
