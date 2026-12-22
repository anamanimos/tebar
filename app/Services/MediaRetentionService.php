<?php

namespace App\Services;

use App\Models\MediaAsset;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MediaRetentionService
{
    public const POLICY_NEVER = 'never';

    public const POLICY_AFTER_UPLOAD = 'after_upload';

    public const POLICY_1D = '1d';

    public const POLICY_3D = '3d';

    public const POLICY_7D = '7d';

    public const POLICY_30D = '30d';

    public function __construct(
        private readonly TelegramStorageService $telegramStorage,
    ) {}

    /**
     * Ordered option labels for UI dropdowns and validation.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::POLICY_NEVER => 'Simpan permanen (jangan hapus otomatis)',
            self::POLICY_AFTER_UPLOAD => 'Langsung hapus setelah terupload',
            self::POLICY_1D => 'Hapus otomatis setelah 1 hari',
            self::POLICY_3D => 'Hapus otomatis setelah 3 hari',
            self::POLICY_7D => 'Hapus otomatis setelah 7 hari',
            self::POLICY_30D => 'Hapus otomatis setelah 30 hari',
        ];
    }

    /**
     * Compact option labels for composer / bulk toolbars.
     *
     * @return array<string, string>
     */
    public static function compactOptions(): array
    {
        return [
            self::POLICY_NEVER => 'Simpan permanen',
            self::POLICY_AFTER_UPLOAD => 'Langsung hapus setelah upload',
            self::POLICY_1D => 'Hapus setelah 1 hari',
            self::POLICY_3D => 'Hapus setelah 3 hari',
            self::POLICY_7D => 'Hapus setelah 7 hari',
            self::POLICY_30D => 'Hapus setelah 30 hari',
        ];
    }

    public static function normalizePolicy(?string $raw, string $fallback = self::POLICY_NEVER): string
    {
        $val = strtolower(trim((string) $raw));

        return match ($val) {
            'never', 'keep', 'permanent' => self::POLICY_NEVER,
            'after_upload', 'immediate', 'now', '0', '0d' => self::POLICY_AFTER_UPLOAD,
            '1', '1d' => self::POLICY_1D,
            '3', '3d' => self::POLICY_3D,
            '7', '7d' => self::POLICY_7D,
            '30', '30d' => self::POLICY_30D,
            default => $fallback,
        };
    }

    public static function daysForPolicy(string $policy): ?int
    {
        return match ($policy) {
            self::POLICY_1D => 1,
            self::POLICY_3D => 3,
            self::POLICY_7D => 7,
            self::POLICY_30D => 30,
            default => null,
        };
    }

    public static function labelForPolicy(string $policy): string
    {
        $options = self::options();

        return $options[self::normalizePolicy($policy)] ?? $options[self::POLICY_NEVER];
    }

    /**
     * Resolve the default auto-delete policy saved by the workspace owner or current user.
     */
    public function resolveDefaultPolicy(?int $settingsUserId = null, ?string $workspaceId = null): string
    {
        $uid = $settingsUserId;
        if ($uid === null) {
            $uid = app(WorkspaceContextResolver::class)->effectiveSettingsUserId($workspaceId);
        }

        if (! Schema::hasTable('settings')) {
            return self::POLICY_NEVER;
        }

        $raw = Setting::getValue('storage.auto_delete_policy', self::POLICY_NEVER, $uid);

        return self::normalizePolicy(is_string($raw) ? $raw : null);
    }

    /**
     * Resolve effective policy using explicit request override when non-empty and not "default".
     */
    public function resolveEffectivePolicy(?string $overridePolicy, ?int $settingsUserId = null, ?string $workspaceId = null): string
    {
        $raw = strtolower(trim((string) $overridePolicy));
        if ($raw !== '' && $raw !== 'default') {
            return self::normalizePolicy($raw);
        }

        return $this->resolveDefaultPolicy($settingsUserId, $workspaceId);
    }

    /**
     * Apply the retention policy immediately after a MediaAsset is uploaded/published to Tebar.
     *
     * @return array{deleted: bool, retention_policy: string, delete_after_at: string|null}
     */
    public function applyAfterUpload(MediaAsset $asset, string $policy, bool $deferImmediateDelete = false): array
    {
        $normalized = self::normalizePolicy($policy);

        if ($normalized === self::POLICY_AFTER_UPLOAD) {
            if ($deferImmediateDelete) {
                $deleteAt = now()->addMinutes(5);
                $this->persistRetentionColumns($asset, self::POLICY_AFTER_UPLOAD, $deleteAt);

                return [
                    'deleted' => false,
                    'retention_policy' => self::POLICY_AFTER_UPLOAD,
                    'delete_after_at' => $deleteAt->toIso8601String(),
                ];
            }

            $this->deleteMediaAsset($asset);

            return [
                'deleted' => true,
                'retention_policy' => self::POLICY_AFTER_UPLOAD,
                'delete_after_at' => null,
            ];
        }

        $days = self::daysForPolicy($normalized);
        if ($days !== null) {
            $deleteAt = now()->addDays($days);
            $this->persistRetentionColumns($asset, $normalized, $deleteAt);

            return [
                'deleted' => false,
                'retention_policy' => $normalized,
                'delete_after_at' => $deleteAt->toIso8601String(),
            ];
        }

        $this->persistRetentionColumns($asset, self::POLICY_NEVER, null);

        return [
            'deleted' => false,
            'retention_policy' => self::POLICY_NEVER,
            'delete_after_at' => null,
        ];
    }

    /**
     * Delete all MediaAssets whose retention window (`delete_after_at`) has elapsed.
     */
    public function pruneExpired(int $limit = 100): int
    {
        if (! Schema::hasTable('media_assets') || ! Schema::hasColumn('media_assets', 'delete_after_at')) {
            return 0;
        }

        $deleted = 0;
        $expired = MediaAsset::query()
            ->whereNotNull('delete_after_at')
            ->where('delete_after_at', '<=', now())
            ->orderBy('delete_after_at')
            ->limit(max(1, $limit))
            ->get();

        foreach ($expired as $asset) {
            if ($this->deleteMediaAsset($asset)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Best-effort throttled prune (at most once per 5 minutes) when browsing gallery/settings.
     */
    public function pruneExpiredThrottled(): int
    {
        try {
            if (! Cache::add('tebar_media_retention_prune_tick', 1, 300)) {
                return 0;
            }

            return $this->pruneExpired(100);
        } catch (Throwable) {
            return 0;
        }
    }

    public function deleteMediaAsset(MediaAsset $asset): bool
    {
        try {
            $this->telegramStorage->deleteAsset($asset);
            $asset->delete();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function persistRetentionColumns(MediaAsset $asset, string $policy, ?Carbon $deleteAfterAt): void
    {
        if (! Schema::hasColumn('media_assets', 'retention_policy') || ! Schema::hasColumn('media_assets', 'delete_after_at')) {
            return;
        }

        $asset->forceFill([
            'retention_policy' => $policy,
            'delete_after_at' => $deleteAfterAt,
        ])->save();
    }
}
