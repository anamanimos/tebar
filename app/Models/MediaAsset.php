<?php

namespace App\Models;

use App\Services\WorkspaceContextResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MediaAsset extends Model
{
    protected $fillable = [
        'user_id',
        'workspace_id',
        'asset_id',
        'stored_file',
        'disk_path',
        'original_name',
        'renamed_name',
        'mime_type',
        'file_size',
        'width',
        'height',
        'source_type',
        'storage_driver',
        'telegram_file_id',
        'telegram_message_id',
        'telegram_chat_id',
        'tebar_media_id',
        'usages',
        'retention_policy',
        'delete_after_at',
    ];

    protected $casts = [
        'usages' => 'array',
        'file_size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'telegram_message_id' => 'integer',
        'delete_after_at' => 'datetime',
    ];

    /**
     * Safely create a MediaAsset record if the `media_assets` table exists.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function recordAsset(array $attributes, ?string $rawBytes = null): ?self
    {
        try {
            if (! Schema::hasTable('media_assets')) {
                return null;
            }

            if ($rawBytes !== null && $rawBytes !== '') {
                $attributes['file_size'] = $attributes['file_size'] ?? strlen($rawBytes);
                if (function_exists('getimagesizefromstring')) {
                    $info = @getimagesizefromstring($rawBytes);
                    if (is_array($info)) {
                        $attributes['width'] = $attributes['width'] ?? ($info[0] ?? null);
                        $attributes['height'] = $attributes['height'] ?? ($info[1] ?? null);
                        if (! empty($info['mime']) && empty($attributes['mime_type'])) {
                            $attributes['mime_type'] = $info['mime'];
                        }
                    }
                }
            }

            if (Schema::hasColumn('media_assets', 'user_id') && empty($attributes['user_id']) && Auth::check()) {
                $attributes['user_id'] = (int) Auth::id();
            }
            if (Schema::hasColumn('media_assets', 'workspace_id') && ! array_key_exists('workspace_id', $attributes)) {
                $activeWs = app(WorkspaceContextResolver::class)->activeWorkspaceId();
                $attributes['workspace_id'] = $activeWs !== '' ? $activeWs : null;
            }

            return static::query()->create($attributes);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Safely look up an asset by bulk asset UUID and stored filename.
     */
    public static function findByBulkFile(?string $assetId, string $storedFile): ?self
    {
        try {
            if (! Schema::hasTable('media_assets')) {
                return null;
            }

            $q = static::query()->where('stored_file', basename($storedFile));
            if ($assetId !== null && $assetId !== '') {
                $q->where('asset_id', $assetId);
            }

            return $q->latest('id')->first();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Append usage records (e.g. account, platform, scheduled time, post ID, keyword) cleanly.
     *
     * @param  array<int, array<string, mixed>>  $entries
     */
    public function appendUsages(array $entries, ?string $renamedName = null, ?string $tebarMediaId = null): void
    {
        try {
            if (! Schema::hasTable('media_assets')) {
                return;
            }

            $existing = is_array($this->usages) ? $this->usages : [];
            $now = now('Asia/Jakarta')->toIso8601String();

            foreach ($entries as $entry) {
                $entry['used_at'] = $entry['used_at'] ?? $now;
                $existing[] = $entry;
            }

            // Avoid duplicate draft rows for the exact same context + account + keyword
            $deduped = [];
            $seen = [];
            foreach ($existing as $item) {
                $sig = implode('|', [
                    (string) ($item['context'] ?? ''),
                    (string) ($item['platform'] ?? ''),
                    (string) ($item['account_id'] ?? ''),
                    (string) ($item['scheduled_at'] ?? ''),
                    (string) ($item['tebar_post_id'] ?? ''),
                    (string) ($item['keyword'] ?? ''),
                ]);
                if (! isset($seen[$sig])) {
                    $seen[$sig] = count($deduped);
                    $deduped[] = $item;
                } else {
                    $deduped[$seen[$sig]] = $item;
                }
            }

            $updates = ['usages' => array_values($deduped)];
            if ($renamedName !== null && trim($renamedName) !== '') {
                $updates['renamed_name'] = trim($renamedName);
            }
            if ($tebarMediaId !== null && trim($tebarMediaId) !== '') {
                $updates['tebar_media_id'] = trim($tebarMediaId);
            }

            $this->update($updates);
        } catch (Throwable) {
            // Non-fatal in schema-less unit test environments
        }
    }
}
