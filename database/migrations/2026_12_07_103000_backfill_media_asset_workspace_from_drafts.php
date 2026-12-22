<?php

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('local_drafts') || ! Schema::hasTable('media_assets') || ! Schema::hasColumn('media_assets', 'workspace_id')) {
            return;
        }

        LocalDraft::query()
            ->whereNotNull('profile_id')
            ->where('profile_id', '!=', '')
            ->orderBy('id')
            ->get()
            ->each(function (LocalDraft $draft): void {
                $profileId = trim((string) $draft->profile_id);
                $payload = is_array($draft->payload) ? $draft->payload : [];
                if ($profileId === '' || $payload === []) {
                    return;
                }

                $assetIds = [];
                $mediaRowIds = [];

                foreach (['asset_id', 'manual_asset_id'] as $key) {
                    if (! empty($payload[$key]) && is_string($payload[$key])) {
                        $assetIds[] = trim($payload[$key]);
                    }
                }
                if (! empty($payload['uploaded_asset_info']['asset_id'])) {
                    $assetIds[] = trim((string) $payload['uploaded_asset_info']['asset_id']);
                }

                foreach ((array) ($payload['batch_items'] ?? []) as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    if (! empty($item['asset_id'])) {
                        $assetIds[] = trim((string) $item['asset_id']);
                    }
                    if (! empty($item['media_asset_id'])) {
                        $mediaRowIds[] = (int) $item['media_asset_id'];
                    }
                }

                $assetIds = array_values(array_unique(array_filter($assetIds)));
                $mediaRowIds = array_values(array_unique(array_filter($mediaRowIds)));

                if ($assetIds !== [] || $mediaRowIds !== []) {
                    MediaAsset::query()
                        ->where(function ($q) {
                            $q->whereNull('workspace_id')->orWhere('workspace_id', '');
                        })
                        ->where(function ($q) use ($assetIds, $mediaRowIds) {
                            if ($assetIds !== []) {
                                $q->whereIn('asset_id', $assetIds);
                            }
                            if ($mediaRowIds !== []) {
                                $assetIds !== [] ? $q->orWhereIn('id', $mediaRowIds) : $q->whereIn('id', $mediaRowIds);
                            }
                        })
                        ->update(['workspace_id' => $profileId]);
                }
            });
    }

    public function down(): void
    {
        // Data backfill migration is non-destructive; nothing to roll back.
    }
};
