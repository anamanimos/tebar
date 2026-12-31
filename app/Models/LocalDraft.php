<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class LocalDraft extends Model
{
    protected $fillable = [
        'kind',
        'profile_id',
        'title',
        'items_count',
        'payload',
    ];

    protected $casts = [
        'items_count' => 'integer',
        'payload' => 'array',
    ];

    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('local_drafts');
        } catch (Throwable) {
            return false;
        }
    }

    public function scopeForWorkspace(Builder $query, string $profileId): Builder
    {
        if ($profileId === '') {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($profileId) {
            $sub->where('profile_id', $profileId)
                ->orWhere('profile_id', '')
                ->orWhereNull('profile_id');
        });
    }

    public function toSummaryArray(bool $includePayload = false): array
    {
        $updatedFormatted = '';
        if ($this->updated_at !== null) {
            $updatedFormatted = Carbon::parse($this->updated_at)
                ->setTimezone('Asia/Jakarta')
                ->format('d M Y · H:i').' WIB';
        }

        $data = [
            'id' => $this->id,
            'kind' => $this->kind,
            'profile_id' => $this->profile_id,
            'title' => $this->title,
            'items_count' => $this->items_count,
            'updated_at_formatted' => $updatedFormatted,
            'resume_url' => $this->kind === 'bulk'
                ? route('posts.bulk', ['draft' => $this->id])
                : route('posts.create', ['draft' => $this->id]),
        ];

        if ($this->kind === 'bulk') {
            $batchItems = is_array($this->payload['batch_items'] ?? null) ? $this->payload['batch_items'] : [];
            $total = count($batchItems);
            $counts = ['published' => 0, 'partial' => 0, 'error' => 0, 'ready' => 0, 'pending' => 0];
            foreach ($batchItems as $it) {
                if (! is_array($it)) {
                    continue;
                }
                $st = (string) ($it['status'] ?? 'pending');
                if ($st === 'published') {
                    $counts['published']++;
                } elseif ($st === 'partial') {
                    $counts['partial']++;
                } elseif ($st === 'error') {
                    $counts['error']++;
                } elseif ($st === 'ready') {
                    $counts['ready']++;
                } else {
                    $counts['pending']++;
                }
            }

            $data['batch_summary'] = [
                'total' => $total,
                'published' => $counts['published'],
                'partial' => $counts['partial'],
                'error' => $counts['error'],
                'ready' => $counts['ready'],
                'pending' => $counts['pending'],
                'is_completed' => $total > 0 && $counts['published'] === $total,
            ];
        }

        if ($includePayload) {
            $data['payload'] = is_array($this->payload) ? $this->payload : [];
        }

        return $data;
    }

    /**
     * Reconcile assigned images on bulk draft items against existing Gallery (`media_assets`) and local disk files.
     * Any non-published item whose assigned image was deleted from Galeri is reverted to `pending` with `media_deleted = true`.
     *
     * @param  array<int, int>|null  $deletedMediaIds
     */
    public function reconcileDeletedGalleryMedia(?array $deletedMediaIds = null, bool $persist = false): int
    {
        if ($this->kind !== 'bulk') {
            return 0;
        }

        $payload = is_array($this->payload) ? $this->payload : [];
        $batchItems = is_array($payload['batch_items'] ?? null) ? $payload['batch_items'] : [];
        $recentUploads = is_array($payload['canvas_recent_uploads'] ?? null) ? $payload['canvas_recent_uploads'] : [];
        $refInfo = is_array($payload['uploaded_asset_info'] ?? null) ? $payload['uploaded_asset_info'] : null;

        $deletedLookup = [];
        if (is_array($deletedMediaIds)) {
            foreach ($deletedMediaIds as $did) {
                $idInt = (int) $did;
                if ($idInt > 0) {
                    $deletedLookup[$idInt] = true;
                }
            }
        }

        $referencedAssetIds = [];
        foreach ($batchItems as $it) {
            if (! is_array($it)) {
                continue;
            }
            $mid = (int) ($it['media_asset_id'] ?? 0);
            if ($mid > 0) {
                $referencedAssetIds[] = $mid;
            }
        }
        foreach ($recentUploads as $ru) {
            if (! is_array($ru)) {
                continue;
            }
            $mid = (int) ($ru['media_asset_id'] ?? 0);
            if ($mid > 0) {
                $referencedAssetIds[] = $mid;
            }
        }
        $referencedAssetIds = array_values(array_unique($referencedAssetIds));

        $existingAssets = [];
        $canCheckMediaTable = Schema::hasTable('media_assets');
        if ($canCheckMediaTable && $referencedAssetIds !== []) {
            $existingAssets = MediaAsset::query()
                ->whereIn('id', $referencedAssetIds)
                ->get(['id', 'disk_path'])
                ->keyBy('id')
                ->all();
        }

        $reconciledCount = 0;
        $payloadChanged = false;
        $disk = Storage::disk('local');

        foreach ($batchItems as $idx => $it) {
            if (! is_array($it)) {
                continue;
            }
            $st = (string) ($it['status'] ?? 'pending');
            if ($st === 'published') {
                continue;
            }

            $mediaAssetId = (int) ($it['media_asset_id'] ?? 0);
            $assetUuid = trim((string) ($it['asset_id'] ?? ''));
            $storedFile = basename(trim((string) ($it['generated_file'] ?? ($it['manual_file'] ?? ''))));
            $hasImageRef = $mediaAssetId > 0 || ($assetUuid !== '' && $storedFile !== '');

            if (! $hasImageRef) {
                continue;
            }

            $isMissing = false;
            if ($mediaAssetId > 0) {
                if (isset($deletedLookup[$mediaAssetId])) {
                    $isMissing = true;
                } elseif ($canCheckMediaTable) {
                    /** @var MediaAsset|null $assetRow */
                    $assetRow = $existingAssets[$mediaAssetId] ?? null;
                    if (! $assetRow) {
                        $isMissing = true;
                    } elseif (is_string($assetRow->disk_path) && $assetRow->disk_path !== '' && ! $disk->exists($assetRow->disk_path)) {
                        $isMissing = true;
                    }
                }
            }

            if (! $isMissing && $assetUuid !== '' && Str::isUuid($assetUuid) && $storedFile !== '') {
                $bulkPath = 'bulk_assets/'.$assetUuid.'/'.$storedFile;
                if (! $disk->exists($bulkPath)) {
                    $isMissing = true;
                }
            }

            if ($isMissing) {
                $doneAccounts = is_array($it['published_account_ids'] ?? null) ? $it['published_account_ids'] : [];
                $it['asset_id'] = '';
                $it['manual_file'] = '';
                $it['generated_file'] = '';
                $it['media_asset_id'] = null;
                $it['preview_url'] = '';
                $it['media_deleted'] = true;
                if ($st === 'partial' && $doneAccounts !== []) {
                    $it['status'] = 'partial';
                    $it['error'] = 'Gambar sebelumnya dihapus dari Galeri. Isi ulang gambar sebelum menjadwalkan akun yang tersisa.';
                } else {
                    $it['status'] = 'pending';
                    $it['error'] = '';
                }
                $batchItems[$idx] = $it;
                $reconciledCount++;
                $payloadChanged = true;
            }
        }

        if ($recentUploads !== []) {
            $filteredRecent = array_values(array_filter($recentUploads, function ($ru) use ($deletedLookup, $canCheckMediaTable, $existingAssets, $disk): bool {
                if (! is_array($ru)) {
                    return false;
                }
                $mid = (int) ($ru['media_asset_id'] ?? 0);
                if ($mid > 0) {
                    if (isset($deletedLookup[$mid])) {
                        return false;
                    }
                    if ($canCheckMediaTable && ! isset($existingAssets[$mid])) {
                        return false;
                    }
                }
                $aUuid = trim((string) ($ru['asset_id'] ?? ''));
                $sFile = basename(trim((string) ($ru['stored_file'] ?? '')));
                if ($aUuid !== '' && Str::isUuid($aUuid) && $sFile !== '' && ! $disk->exists('bulk_assets/'.$aUuid.'/'.$sFile)) {
                    return false;
                }

                return true;
            }));
            if (count($filteredRecent) !== count($recentUploads)) {
                $payload['canvas_recent_uploads'] = $filteredRecent;
                $payloadChanged = true;
            }
        }

        if ($refInfo !== null) {
            $refUuid = trim((string) ($refInfo['asset_id'] ?? ''));
            $refFile = basename(trim((string) ($refInfo['reference_file'] ?? '')));
            if ($refUuid !== '' && Str::isUuid($refUuid) && $refFile !== '' && ! $disk->exists('bulk_assets/'.$refUuid.'/'.$refFile)) {
                $payload['uploaded_asset_info'] = null;
                $payloadChanged = true;
            }
        }

        if ($payloadChanged) {
            $payload['batch_items'] = $batchItems;
            $this->payload = $payload;
            if ($persist) {
                $this->update(['payload' => $payload]);
            }
        }

        return $reconciledCount;
    }

    /**
     * Reconcile all saved bulk drafts after one or more Gallery assets are deleted.
     *
     * @param  array<int, int>  $deletedMediaIds
     */
    public static function reconcileBulkDraftsForDeletedAssets(array $deletedMediaIds = []): int
    {
        if (! static::tableReady()) {
            return 0;
        }

        $total = 0;
        foreach (static::query()->where('kind', 'bulk')->get() as $draft) {
            $total += $draft->reconcileDeletedGalleryMedia($deletedMediaIds !== [] ? $deletedMediaIds : null, true);
        }

        return $total;
    }
}
