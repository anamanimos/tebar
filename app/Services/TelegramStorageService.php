<?php

namespace App\Services;

use App\Models\MediaAsset;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TelegramStorageService
{
    public const DRIVER_LOCAL = 'local';

    public const DRIVER_TELEGRAM = 'telegram';

    public const DRIVER_HYBRID = 'telegram_hybrid';

    private const API_BASE = 'https://api.telegram.org';

    /**
     * Resolve effective storage driver and Telegram credentials from `settings` table or config.
     *
     * @return array{driver: string, bot_token: string, chat_id: string}
     */
    public function resolveConfig(?int $settingsUserId = null): array
    {
        $uid = $settingsUserId ?? app(WorkspaceContextResolver::class)->effectiveSettingsUserId();
        $stored = Setting::getMany([
            'storage.driver',
            'storage.telegram.bot_token',
            'storage.telegram.chat_id',
        ], $uid);

        $driver = trim((string) ($stored['storage.driver'] ?? config('services.telegram_storage.driver', self::DRIVER_LOCAL)));
        if (! in_array($driver, [self::DRIVER_LOCAL, self::DRIVER_TELEGRAM, self::DRIVER_HYBRID], true)) {
            $driver = self::DRIVER_LOCAL;
        }

        return [
            'driver' => $driver,
            'bot_token' => trim((string) ($stored['storage.telegram.bot_token'] ?? config('services.telegram_storage.bot_token', ''))),
            'chat_id' => trim((string) ($stored['storage.telegram.chat_id'] ?? config('services.telegram_storage.chat_id', ''))),
        ];
    }

    public function isTelegramEnabled(): bool
    {
        $cfg = $this->resolveConfig();

        return in_array($cfg['driver'], [self::DRIVER_TELEGRAM, self::DRIVER_HYBRID], true)
            && $cfg['bot_token'] !== ''
            && $cfg['chat_id'] !== '';
    }

    /**
     * Store bytes according to active driver (`local`, `telegram`, or `telegram_hybrid`).
     *
     * @return array{
     *   storage_driver: string,
     *   telegram_file_id: string|null,
     *   telegram_message_id: int|null,
     *   telegram_chat_id: string|null
     * }
     */
    /**
     * Store bytes directly on the local disk (`storage/app`) without sending to Telegram.
     *
     * @return array{
     *   storage_driver: string,
     *   telegram_file_id: string|null,
     *   telegram_message_id: int|null,
     *   telegram_chat_id: string|null
     * }
     */
    public function putLocalBytes(string $diskPath, string $bytes): array
    {
        Storage::disk('local')->put($diskPath, $bytes);

        return [
            'storage_driver' => self::DRIVER_LOCAL,
            'telegram_file_id' => null,
            'telegram_message_id' => null,
            'telegram_chat_id' => null,
        ];
    }

    /**
     * Store bytes according to active driver (`local`, `telegram`, or `telegram_hybrid`).
     * Falls back cleanly to local disk if Telegram Bot API hits rate limiting (`Too Many Requests`).
     *
     * @return array{
     *   storage_driver: string,
     *   telegram_file_id: string|null,
     *   telegram_message_id: int|null,
     *   telegram_chat_id: string|null
     * }
     */
    public function putBytes(string $diskPath, string $bytes, string $filename, string $caption = '', ?int $settingsUserId = null, bool $fallbackToLocalOnRateLimit = true): array
    {
        $cfg = $this->resolveConfig($settingsUserId);
        $driver = $cfg['driver'];

        if (in_array($driver, [self::DRIVER_TELEGRAM, self::DRIVER_HYBRID], true)) {
            if ($cfg['bot_token'] === '' || $cfg['chat_id'] === '') {
                throw new RuntimeException('Storage Telegram aktif, tetapi Bot Token atau Channel ID belum diisi di Pengaturan.');
            }

            try {
                $uploaded = $this->sendDocumentToTelegram(
                    $cfg['bot_token'],
                    $cfg['chat_id'],
                    $bytes,
                    $filename,
                    $caption
                );
            } catch (RuntimeException $e) {
                if ($fallbackToLocalOnRateLimit && $this->isTelegramRateLimitMessage($e->getMessage())) {
                    return $this->putLocalBytes($diskPath, $bytes);
                }

                throw $e;
            }

            if ($driver === self::DRIVER_HYBRID) {
                Storage::disk('local')->put($diskPath, $bytes);
            }

            return [
                'storage_driver' => $driver,
                'telegram_file_id' => $uploaded['file_id'],
                'telegram_message_id' => $uploaded['message_id'],
                'telegram_chat_id' => $cfg['chat_id'],
            ];
        }

        return $this->putLocalBytes($diskPath, $bytes);
    }

    /**
     * Check whether an asset is readable either from local disk or Telegram storage.
     */
    public function exists(?string $diskPath, ?string $telegramFileId, ?int $settingsUserId = null): bool
    {
        if ($diskPath !== null && $diskPath !== '' && Storage::disk('local')->exists($diskPath)) {
            return true;
        }

        $cfg = $this->resolveConfig($settingsUserId);

        return $telegramFileId !== null && $telegramFileId !== '' && $cfg['bot_token'] !== '';
    }

    /**
     * Read bytes from local disk first, or download transparently from Telegram Bot API.
     */
    public function getBytes(?string $diskPath, ?string $telegramFileId, ?int $settingsUserId = null): ?string
    {
        if ($diskPath !== null && $diskPath !== '' && Storage::disk('local')->exists($diskPath)) {
            return (string) Storage::disk('local')->get($diskPath);
        }

        if ($telegramFileId === null || $telegramFileId === '') {
            return null;
        }

        $cfg = $this->resolveConfig($settingsUserId);
        if ($cfg['bot_token'] === '') {
            return null;
        }

        $bytes = $this->downloadByFileId($cfg['bot_token'], $telegramFileId);
        if ($bytes !== null && $cfg['driver'] === self::DRIVER_HYBRID && $diskPath !== null && $diskPath !== '') {
            Storage::disk('local')->put($diskPath, $bytes);
        }

        return $bytes;
    }

    /**
     * Remove local copy and best-effort delete the backing Telegram message.
     */
    public function deleteAsset(MediaAsset $asset): void
    {
        if ($asset->disk_path !== '' && Storage::disk('local')->exists($asset->disk_path)) {
            Storage::disk('local')->delete($asset->disk_path);
        }

        if ($asset->telegram_message_id) {
            $ownerUid = $asset->workspace_id
                ? app(WorkspaceContextResolver::class)->effectiveSettingsUserId((string) $asset->workspace_id)
                : ($asset->user_id ? (int) $asset->user_id : null);
            $cfg = $this->resolveConfig($ownerUid);
            $chatId = trim((string) ($asset->telegram_chat_id ?: $cfg['chat_id']));
            if ($cfg['bot_token'] !== '' && $chatId !== '') {
                try {
                    Http::timeout(10)->post(self::API_BASE.'/bot'.$cfg['bot_token'].'/deleteMessage', [
                        'chat_id' => $chatId,
                        'message_id' => (int) $asset->telegram_message_id,
                    ]);
                } catch (Throwable) {
                    // Telegram prevents deleting messages > 48h old; ignore safely
                }
            }
        }
    }

    /**
     * Verify Bot Token (`getMe`) and Private Channel access (`getChat`).
     *
     * @return array{ok: bool, bot_username: string|null, chat_title: string|null, chat_type: string|null, message: string}
     */
    public function testConnection(?string $botToken = null, ?string $chatId = null, ?int $settingsUserId = null): array
    {
        $cfg = $this->resolveConfig($settingsUserId);
        $token = trim((string) ($botToken ?: $cfg['bot_token']));
        $targetChat = trim((string) ($chatId ?: $cfg['chat_id']));

        if ($token === '' || $targetChat === '') {
            return [
                'ok' => false,
                'bot_username' => null,
                'chat_title' => null,
                'chat_type' => null,
                'message' => 'Bot Token dan Channel/Chat ID wajib diisi.',
            ];
        }

        $meRes = Http::timeout(15)->get(self::API_BASE.'/bot'.$token.'/getMe');
        $meJson = $meRes->json();
        if (! $meRes->successful() || ! ($meJson['ok'] ?? false)) {
            return [
                'ok' => false,
                'bot_username' => null,
                'chat_title' => null,
                'chat_type' => null,
                'message' => 'Bot Token tidak valid: '.(string) ($meJson['description'] ?? 'HTTP '.$meRes->status()),
            ];
        }

        $botUsername = '@'.ltrim((string) ($meJson['result']['username'] ?? 'bot'), '@');

        $chatRes = Http::timeout(15)->get(self::API_BASE.'/bot'.$token.'/getChat', [
            'chat_id' => $targetChat,
        ]);
        $chatJson = $chatRes->json();
        if (! $chatRes->successful() || ! ($chatJson['ok'] ?? false)) {
            return [
                'ok' => false,
                'bot_username' => $botUsername,
                'chat_title' => null,
                'chat_type' => null,
                'message' => "Bot {$botUsername} terhubung, tetapi gagal mengakses channel/chat ({$targetChat}): ".(string) ($chatJson['description'] ?? 'Pastikan bot sudah jadi Admin channel.'),
            ];
        }

        $chatTitle = (string) ($chatJson['result']['title'] ?? $chatJson['result']['username'] ?? $targetChat);
        $chatType = (string) ($chatJson['result']['type'] ?? 'channel');

        return [
            'ok' => true,
            'bot_username' => $botUsername,
            'chat_title' => $chatTitle,
            'chat_type' => $chatType,
            'message' => "Terhubung ke {$botUsername} → {$chatTitle} ({$chatType}).",
        ];
    }

    /**
     * Push existing local-only MediaAsset files into the configured Telegram Private Channel.
     *
     * @return array{ok: bool, migrated: int, skipped: int, failed: int, message: string}
     */
    public function syncLocalAssets(int $limit = 50, ?int $userId = null): array
    {
        $cfg = $this->resolveConfig($userId);
        if ($cfg['bot_token'] === '' || $cfg['chat_id'] === '') {
            return [
                'ok' => false,
                'migrated' => 0,
                'skipped' => 0,
                'failed' => 0,
                'message' => 'Simpan Bot Token dan Channel ID terlebih dahulu.',
            ];
        }

        $query = MediaAsset::query()
            ->where(function ($q) {
                $q->whereNull('telegram_file_id')->orWhere('telegram_file_id', '');
            });

        if ($userId !== null) {
            $ownedWsIds = \Illuminate\Support\Facades\Schema::hasTable('workspaces')
                ? \App\Models\Workspace::query()->where('owner_id', $userId)->pluck('id')->map(fn ($id) => (string) $id)->all()
                : [];

            $query->where(function ($q) use ($userId, $ownedWsIds) {
                $q->where('user_id', $userId);
                if ($ownedWsIds !== []) {
                    $q->orWhereIn('workspace_id', $ownedWsIds);
                }
            });
        }

        $assets = $query
            ->latest('id')
            ->limit($limit)
            ->get();

        $migrated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($assets as $asset) {
            if ($asset->disk_path === '' || ! Storage::disk('local')->exists($asset->disk_path)) {
                $skipped++;
                continue;
            }

            try {
                $bytes = (string) Storage::disk('local')->get($asset->disk_path);
                $name = $asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file);
                $uploaded = $this->sendDocumentToTelegram(
                    $cfg['bot_token'],
                    $cfg['chat_id'],
                    $bytes,
                    $name,
                    "TEBAR Media #{$asset->id} ({$asset->source_type})"
                );

                $asset->update([
                    'storage_driver' => $cfg['driver'] === self::DRIVER_TELEGRAM ? self::DRIVER_TELEGRAM : self::DRIVER_HYBRID,
                    'telegram_file_id' => $uploaded['file_id'],
                    'telegram_message_id' => $uploaded['message_id'],
                    'telegram_chat_id' => $cfg['chat_id'],
                ]);

                if ($cfg['driver'] === self::DRIVER_TELEGRAM) {
                    Storage::disk('local')->delete($asset->disk_path);
                }

                $migrated++;
            } catch (Throwable) {
                $failed++;
            }
        }

        $remainingQuery = MediaAsset::query()
            ->where(function ($q) {
                $q->whereNull('telegram_file_id')->orWhere('telegram_file_id', '');
            });
        if ($userId !== null) {
            $ownedWsIds = $ownedWsIds ?? (\Illuminate\Support\Facades\Schema::hasTable('workspaces')
                ? \App\Models\Workspace::query()->where('owner_id', $userId)->pluck('id')->map(fn ($id) => (string) $id)->all()
                : []);

            $remainingQuery->where(function ($q) use ($userId, $ownedWsIds) {
                $q->where('user_id', $userId);
                if ($ownedWsIds !== []) {
                    $q->orWhereIn('workspace_id', $ownedWsIds);
                }
            });
        }
        $remaining = $remainingQuery->count();

        return [
            'ok' => true,
            'migrated' => $migrated,
            'skipped' => $skipped,
            'failed' => $failed,
            'remaining_unsynced' => $remaining,
            'message' => "Migrasi selesai: {$migrated} file diunggah ke Telegram, {$skipped} dilewati, {$failed} gagal.",
        ];
    }

    /**
     * @return array{file_id: string, message_id: int}
     */
    private function sendDocumentToTelegram(string $token, string $chatId, string $bytes, string $filename, string $caption = ''): array
    {
        if (strlen($bytes) > 50 * 1024 * 1024) {
            throw new RuntimeException('Ukuran file melebihi batas 50 MB Telegram Bot API.');
        }

        $safeFilename = basename($filename) ?: 'media.png';
        $fields = [
            'chat_id' => $chatId,
            'disable_content_type_detection' => 'true',
        ];
        if (trim($caption) !== '') {
            $fields['caption'] = Str::limit(trim($caption), 1000, '');
        }

        $attempt = 0;
        while (true) {
            $attempt++;
            $response = Http::timeout(60)
                ->attach('document', $bytes, $safeFilename)
                ->post(self::API_BASE.'/bot'.$token.'/sendDocument', $fields);

            $json = $response->json();
            if ($response->successful() && ($json['ok'] ?? false)) {
                break;
            }

            $desc = is_array($json) ? (string) ($json['description'] ?? '') : '';
            $retryAfter = is_array($json['parameters'] ?? null)
                ? (int) ($json['parameters']['retry_after'] ?? 0)
                : 0;
            if ($retryAfter <= 0 && preg_match('/retry after\s+(\d+)/i', $desc, $m)) {
                $retryAfter = (int) $m[1];
            }

            $isRateLimit = $response->status() === 429 || $this->isTelegramRateLimitMessage($desc);
            if ($isRateLimit && $retryAfter > 0 && $retryAfter <= 4 && $attempt < 2) {
                sleep($retryAfter + 1);
                continue;
            }

            throw new RuntimeException('Upload ke Telegram gagal: '.($desc !== '' ? $desc : 'HTTP '.$response->status()));
        }

        $result = $json['result'] ?? [];
        $fileId = (string) ($result['document']['file_id']
            ?? $result['video']['file_id']
            ?? $result['animation']['file_id']
            ?? $result['audio']['file_id']
            ?? '');

        if ($fileId === '' && ! empty($result['photo']) && is_array($result['photo'])) {
            $lastPhoto = end($result['photo']);
            $fileId = is_array($lastPhoto) ? (string) ($lastPhoto['file_id'] ?? '') : '';
        }

        if ($fileId === '') {
            throw new RuntimeException('Telegram tidak mengembalikan file_id pada respons sendDocument.');
        }

        return [
            'file_id' => $fileId,
            'message_id' => (int) ($result['message_id'] ?? 0),
        ];
    }

    private function isTelegramRateLimitMessage(string $message): bool
    {
        return (bool) preg_match('/too many requests|retry after|flood/i', $message);
    }

    private function downloadByFileId(string $token, string $fileId): ?string
    {
        $pathCacheKey = 'tg_file_path_'.sha1($token.'|'.$fileId);
        $filePath = Cache::get($pathCacheKey);

        if (! is_string($filePath) || $filePath === '') {
            $metaRes = Http::timeout(20)->get(self::API_BASE.'/bot'.$token.'/getFile', [
                'file_id' => $fileId,
            ]);
            $metaJson = $metaRes->json();
            if (! $metaRes->successful() || ! ($metaJson['ok'] ?? false)) {
                return null;
            }
            $filePath = (string) ($metaJson['result']['file_id'] ?? '') !== ''
                ? (string) ($metaJson['result']['file_path'] ?? '')
                : (string) ($metaJson['result']['file_path'] ?? '');

            if ($filePath === '') {
                return null;
            }

            Cache::put($pathCacheKey, $filePath, now()->addMinutes(45));
        }

        $dlRes = Http::timeout(60)->get(self::API_BASE.'/file/bot'.$token.'/'.ltrim($filePath, '/'));
        if (! $dlRes->successful()) {
            Cache::forget($pathCacheKey);

            return null;
        }

        return $dlRes->body();
    }
}
