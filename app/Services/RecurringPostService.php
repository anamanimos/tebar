<?php

namespace App\Services;

use App\Models\InstagramConnection;
use App\Models\MediaAsset;
use App\Models\RecurringPostRun;
use App\Models\RecurringPostSchedule;
use App\Models\User;
use App\Models\WhatsappConnection;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class RecurringPostService
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly TebarPostService $postService,
        private readonly AiograpiService $aiograpiService,
        private readonly GowaService $gowaService,
    ) {}

    /**
     * Dispatch a single post payload across Tebar REST API, Aiograpi Instagram, and GOWA WhatsApp Status/Newsletter targets.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, array<string, mixed>>|null  $accountMap
     * @return array{
     *     ok: bool,
     *     http_status: int,
     *     error_message: string,
     *     tebar_dispatched: bool,
     *     tebar_post_id: string,
     *     aiograpi_results: array<int, array<string, mixed>>,
     *     gowa_results: array<int, array<string, mixed>>,
     *     partial_errors: array<int, string>,
     *     messages: array<int, string>
     * }
     */
    public function dispatchPayload(
        array $payload,
        ?array $accountMap = null,
        ?string $sessionKey = null,
        ?string $workspaceId = null,
        ?User $user = null
    ): array {
        if ($accountMap === null) {
            $accsPayload = $this->accountService->listAccounts($sessionKey, $workspaceId, false);
            $accountMap = [];
            foreach ($accsPayload['accounts'] as $a) {
                $accountMap[(string) ($a['id'] ?? '')] = $a;
            }
        }

        $normalizedTargets = [];
        if (! empty($payload['targets']) && is_array($payload['targets'])) {
            $normalizedTargets = $payload['targets'];
        } else {
            foreach ((array) ($payload['account_ids'] ?? []) as $aid) {
                $normalizedTargets[] = ['account_id' => (string) $aid];
            }
        }

        $tebarTargets = [];
        $aiograpiTargets = [];
        $gowaTargets = [];

        foreach ($normalizedTargets as $t) {
            if (! is_array($t)) {
                continue;
            }
            $aid = trim((string) ($t['account_id'] ?? ''));
            if ($aid === '') {
                continue;
            }
            $opts = is_array($t['options'] ?? null) ? $t['options'] : [];
            $via = strtolower(trim((string) ($t['publish_via'] ?? ($opts['publish_via'] ?? ''))));
            $accInfo = $accountMap[$aid] ?? null;
            $provider = (string) ($accInfo['provider'] ?? '');

            $isGowa = str_starts_with($aid, 'wa:')
                || str_starts_with($aid, 'wa_nl:')
                || in_array($provider, ['gowa_whatsapp', 'gowa_whatsapp_newsletter'], true);

            if ($isGowa) {
                $gowaTargets[] = $t;
                continue;
            }

            $isAiograpiOnly = str_starts_with($aid, 'ig_priv:')
                || $provider === 'aiograpi_instagram';

            if ($isAiograpiOnly || $via === 'aiograpi') {
                $aiograpiTargets[] = $t;
            } else {
                unset(
                    $opts['publish_via'],
                    $opts['ig_media_mode'],
                    $opts['video_as'],
                    $opts['reel_cover_mode'],
                    $opts['cover_name'],
                    $opts['cover_preview_url'],
                    $opts['cover_media_asset_id']
                );
                $cleanTarget = ['account_id' => $aid];
                if (array_key_exists('content', $t)) {
                    $cleanTarget['content'] = $t['content'];
                }
                if ($opts !== []) {
                    if (array_key_exists('thumb_offset_ms', $opts) && $opts['thumb_offset_ms'] !== '' && $opts['thumb_offset_ms'] !== null) {
                        $opts['thumb_offset_ms'] = max(0, (int) $opts['thumb_offset_ms']);
                    }
                    $cleanTarget['options'] = $opts;
                }
                $tebarTargets[] = $cleanTarget;
            }
        }

        $localAssets = $this->resolveReferencedMediaAssets(
            (array) ($payload['media_asset_ids'] ?? []),
            (array) ($payload['media_ids'] ?? [])
        );

        if ($aiograpiTargets !== []) {
            if ($err = $this->validateAiograpiTargets($payload, $aiograpiTargets)) {
                return $this->errorResult($err);
            }
        }

        $messages = [];
        $partialErrors = [];
        $tebarDispatched = false;
        $tebarPostId = '';
        $aiograpiResults = [];
        $gowaResults = [];

        // 1. Dispatch Tebar REST API targets
        if ($tebarTargets !== []) {
            $tebarMediaIds = [];
            foreach ((array) ($payload['media_ids'] ?? []) as $mid) {
                $midStr = trim((string) $mid);
                if ($midStr !== '' && ! str_starts_with($midStr, 'local:')) {
                    $tebarMediaIds[] = $midStr;
                }
            }
            foreach ($localAssets as $asset) {
                if (is_string($asset->tebar_media_id) && $asset->tebar_media_id !== '') {
                    if (! in_array($asset->tebar_media_id, $tebarMediaIds, true)) {
                        $tebarMediaIds[] = $asset->tebar_media_id;
                    }
                    continue;
                }
                if (is_string($asset->disk_path) && $asset->disk_path !== '' && Storage::disk('local')->exists($asset->disk_path)) {
                    $filename = (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file));
                    $absPath = Storage::disk('local')->path($asset->disk_path);
                    $stream = is_file($absPath) ? @fopen($absPath, 'rb') : false;
                    try {
                        $bytesOrStream = is_resource($stream) ? $stream : (string) Storage::disk('local')->get($asset->disk_path);
                        $upRes = $this->postService->uploadMedia($filename, $bytesOrStream, $sessionKey, $workspaceId);
                    } finally {
                        if (is_resource($stream)) {
                            @fclose($stream);
                        }
                    }
                    if (! ($upRes['ok'] ?? false)) {
                        $errMsg = (string) ($upRes['error']['message'] ?? 'Gagal mengunggah media lokal ke Tebar API.');
                        if ($aiograpiTargets === [] && $gowaTargets === []) {
                            return $this->errorResult($errMsg, ($upRes['status'] ?? 422) >= 400 ? (int) $upRes['status'] : 422);
                        }
                        $partialErrors[] = 'Tebar API: '.$errMsg;
                        break;
                    }
                    $uploadedId = (string) ($upRes['body']['data']['id'] ?? $upRes['body']['id'] ?? '');
                    if ($uploadedId !== '') {
                        $asset->update(['tebar_media_id' => $uploadedId]);
                        $tebarMediaIds[] = $uploadedId;
                    }
                }
            }

            foreach ($tebarTargets as $idx => $t) {
                $coverRef = trim((string) ($t['options']['cover_media_id'] ?? ''));
                if (str_starts_with($coverRef, 'local:')) {
                    $coverAssetId = (int) substr($coverRef, 6);
                    /** @var MediaAsset|null $coverAsset */
                    $coverAsset = $coverAssetId > 0 ? MediaAsset::query()->find($coverAssetId) : null;
                    if (! $coverAsset || ! is_string($coverAsset->disk_path) || $coverAsset->disk_path === '' || ! Storage::disk('local')->exists($coverAsset->disk_path)) {
                        $errMsg = 'File gambar Cover Reels lokal tidak ditemukan untuk diunggah ke Tebar API.';
                        if ($aiograpiTargets === [] && $gowaTargets === []) {
                            return $this->errorResult($errMsg);
                        }
                        $partialErrors[] = 'Tebar API: '.$errMsg;
                        continue;
                    }
                    if (is_string($coverAsset->tebar_media_id) && $coverAsset->tebar_media_id !== '') {
                        $tebarTargets[$idx]['options']['cover_media_id'] = $coverAsset->tebar_media_id;
                    } else {
                        $coverFilename = (string) ($coverAsset->renamed_name ?: ($coverAsset->original_name ?: $coverAsset->stored_file));
                        $coverAbs = Storage::disk('local')->path($coverAsset->disk_path);
                        $coverStream = is_file($coverAbs) ? @fopen($coverAbs, 'rb') : false;
                        try {
                            $coverPayload = is_resource($coverStream) ? $coverStream : (string) Storage::disk('local')->get($coverAsset->disk_path);
                            $coverUp = $this->postService->uploadMedia($coverFilename, $coverPayload, $sessionKey, $workspaceId);
                        } finally {
                            if (is_resource($coverStream)) {
                                @fclose($coverStream);
                            }
                        }
                        if (! ($coverUp['ok'] ?? false)) {
                            $errMsg = (string) ($coverUp['error']['message'] ?? 'Gagal mengunggah gambar Cover Reels ke Tebar API.');
                            if ($aiograpiTargets === [] && $gowaTargets === []) {
                                return $this->errorResult($errMsg, ($coverUp['status'] ?? 422) >= 400 ? (int) $coverUp['status'] : 422);
                            }
                            $partialErrors[] = 'Tebar API: '.$errMsg;
                            continue;
                        }
                        $uploadedCoverId = (string) ($coverUp['body']['data']['id'] ?? $coverUp['body']['id'] ?? '');
                        if ($uploadedCoverId === '') {
                            $errMsg = 'Server Tebar API tidak mengembalikan ID media untuk Cover Reels.';
                            if ($aiograpiTargets === [] && $gowaTargets === []) {
                                return $this->errorResult($errMsg);
                            }
                            $partialErrors[] = 'Tebar API: '.$errMsg;
                            continue;
                        }
                        $coverAsset->update(['tebar_media_id' => $uploadedCoverId]);
                        $tebarTargets[$idx]['options']['cover_media_id'] = $uploadedCoverId;
                    }
                }
            }

            $tebarPayload = $payload;
            $tebarPayload['targets'] = $tebarTargets;
            unset($tebarPayload['account_ids'], $tebarPayload['media_asset_ids'], $tebarPayload['publish_mode'], $tebarPayload['recurring']);
            $tebarPayload['media_ids'] = $tebarMediaIds;

            $result = $this->postService->createPost($tebarPayload, $sessionKey, $workspaceId);
            if (! $result['ok']) {
                $errMsg = (string) ($result['error']['message'] ?? 'Gagal memposting ke Tebar API.');
                if ($aiograpiTargets === [] && $gowaTargets === []) {
                    return $this->errorResult($errMsg, $result['status'] >= 400 ? (int) $result['status'] : 422);
                }
                $partialErrors[] = 'Tebar API: '.$errMsg;
            } else {
                $tebarDispatched = true;
                $postData = $result['body']['data'] ?? $result['body'];
                $tebarPostId = is_array($postData) ? (string) ($postData['id'] ?? '') : '';
                $messages[] = 'Berhasil dikirim ke Tebar API.';

                if ($tebarMediaIds !== [] && Schema::hasTable('media_assets')) {
                    $targetEntries = [];
                    foreach ($tebarTargets as $t) {
                        $aid = (string) $t['account_id'];
                        $accInfo = $accountMap[$aid] ?? null;
                        $targetEntries[] = [
                            'context' => 'composer_post',
                            'platform' => $accInfo['platform'] ?? 'unknown',
                            'platform_label' => $accInfo['platform_label'] ?? 'Platform',
                            'account_id' => $aid,
                            'account_name' => $accInfo['display_name'] ?? $aid,
                            'scheduled_at' => $payload['scheduled_at'] ?? null,
                            'tebar_post_id' => $tebarPostId !== '' ? $tebarPostId : null,
                            'caption_excerpt' => Str::limit((string) ($payload['content'] ?? ''), 90),
                        ];
                    }
                    if ($targetEntries !== []) {
                        MediaAsset::query()
                            ->whereIn('tebar_media_id', $tebarMediaIds)
                            ->get()
                            ->each(fn (MediaAsset $asset) => $asset->appendUsages($targetEntries));
                    }
                }
            }
        }

        // 2. Dispatch Aiograpi Instagram targets
        if ($aiograpiTargets !== []) {
            $mediaItems = $localAssets->map(fn (MediaAsset $asset) => [
                'path' => Storage::disk('local')->path($asset->disk_path),
                'filename' => (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file)),
                'mime_type' => (string) ($asset->mime_type ?? ''),
            ])->values()->all();

            foreach ($aiograpiTargets as $t) {
                $aid = trim((string) $t['account_id']);
                $accInfo = $accountMap[$aid] ?? null;
                $conn = $this->resolveAiograpiConnectionForTarget($aid, $accInfo, $workspaceId, $user);
                if (! $conn) {
                    $partialErrors[] = "Akun {$aid} tidak memiliki koneksi Aiograpi yang aktif/dapat diakses.";
                    continue;
                }

                $targetContent = trim((string) (($t['content'] ?? null) !== null && trim((string) $t['content']) !== ''
                    ? $t['content']
                    : ($payload['content'] ?? '')));
                $opts = is_array($t['options'] ?? null) ? $t['options'] : [];

                $pub = $this->aiograpiService->publishMediaAssets($conn, $mediaItems, $targetContent, $opts);
                $aiograpiResults[] = [
                    'account_id' => $aid,
                    'username' => '@'.($conn->username ?: $conn->session_name),
                    'ok' => $pub['ok'],
                    'endpoint' => $pub['endpoint'],
                    'media_id' => $pub['media_id'],
                    'permalink' => $pub['permalink'],
                    'message' => $pub['message'],
                    'comment_error' => $pub['comment_error'],
                ];

                if ($pub['ok']) {
                    $messages[] = $pub['message'];
                    if (! empty($pub['comment_error'])) {
                        $partialErrors[] = '@'.($conn->username ?: $conn->session_name).' (komentar pertama): '.$pub['comment_error'];
                    }
                    $usageEntry = [[
                        'context' => count($mediaItems) >= 2 ? 'composer_aiograpi_carousel' : 'composer_aiograpi_post',
                        'platform' => 'instagram',
                        'platform_label' => 'Instagram (Aiograpi)',
                        'account_id' => $aid,
                        'account_name' => $conn->display_name ?: '@'.($conn->username ?: $conn->session_name),
                        'scheduled_at' => null,
                        'tebar_post_id' => $pub['media_id'],
                        'permalink' => $pub['permalink'],
                        'caption_excerpt' => Str::limit($targetContent, 90),
                    ]];
                    $localAssets->each(fn (MediaAsset $asset) => $asset->appendUsages($usageEntry));
                } else {
                    $partialErrors[] = '@'.($conn->username ?: $conn->session_name).': '.$pub['message'];
                }
            }
        }

        // 3. Dispatch GOWA WhatsApp Status (status@broadcast) & Newsletter (@newsletter)
        if ($gowaTargets !== []) {
            $firstLocalAsset = $localAssets->first(
                fn (MediaAsset $a) => is_string($a->disk_path) && $a->disk_path !== '' && Storage::disk('local')->exists($a->disk_path)
            );
            $localFilePayload = $firstLocalAsset ? [
                'path' => Storage::disk('local')->path($firstLocalAsset->disk_path),
                'filename' => (string) ($firstLocalAsset->renamed_name ?: ($firstLocalAsset->original_name ?: $firstLocalAsset->stored_file)),
                'mime_type' => (string) ($firstLocalAsset->mime_type ?? ''),
            ] : null;
            $firstMediaUrl = collect((array) ($payload['media_urls'] ?? []))->map(fn ($u) => trim((string) $u))->first(fn ($u) => $u !== '');

            foreach ($gowaTargets as $t) {
                $aid = trim((string) $t['account_id']);
                $accInfo = $accountMap[$aid] ?? null;
                [$waConn, $targetJid] = $this->resolveWhatsappTarget($aid, $accInfo, $workspaceId, $user);

                if (! $waConn) {
                    $partialErrors[] = "Perangkat WhatsApp {$aid} tidak ditemukan atau tidak dapat diakses.";
                    continue;
                }
                if ($waConn->status !== 'active') {
                    $partialErrors[] = ($waConn->display_name ?: 'WhatsApp').' sedang terputus (status: '.$waConn->status.').';
                    continue;
                }

                $targetContent = trim((string) (($t['content'] ?? null) !== null && trim((string) $t['content']) !== ''
                    ? $t['content']
                    : ($payload['content'] ?? '')));

                try {
                    $sent = $this->gowaService->sendStatusWithMedia(
                        $waConn,
                        $targetContent,
                        $localFilePayload ? null : ($firstMediaUrl ?: null),
                        $localFilePayload,
                        $targetJid
                    );
                    $label = $targetJid === 'status@broadcast' ? 'Status WA' : 'WA Newsletter';
                    $display = $waConn->display_name ?: ($waConn->phone ?: 'WhatsApp');
                    $msg = "{$label} ({$display}) berhasil dikirim.";
                    $messages[] = $msg;
                    $gowaResults[] = [
                        'account_id' => $aid,
                        'name' => $display,
                        'target_jid' => $targetJid,
                        'ok' => true,
                        'message_id' => $sent['message_id'],
                        'message' => $msg,
                    ];

                    if ($firstLocalAsset) {
                        $firstLocalAsset->appendUsages([[
                            'context' => $targetJid === 'status@broadcast' ? 'composer_gowa_status' : 'composer_gowa_newsletter',
                            'platform' => 'whatsapp',
                            'platform_label' => $label,
                            'account_id' => $aid,
                            'account_name' => $display,
                            'scheduled_at' => null,
                            'tebar_post_id' => $sent['message_id'],
                            'caption_excerpt' => Str::limit($targetContent, 90),
                        ]]);
                    }
                } catch (Throwable $e) {
                    $err = $e->getMessage();
                    $partialErrors[] = ($waConn->display_name ?: $aid).': '.$err;
                    $gowaResults[] = [
                        'account_id' => $aid,
                        'name' => $waConn->display_name ?: $aid,
                        'target_jid' => $targetJid,
                        'ok' => false,
                        'message_id' => null,
                        'message' => $err,
                    ];
                }
            }
        }

        $aiograpiOkCount = count(array_filter($aiograpiResults, fn (array $r) => ! empty($r['ok'])));
        $gowaOkCount = count(array_filter($gowaResults, fn (array $r) => ! empty($r['ok'])));
        $anyOk = $tebarDispatched || $aiograpiOkCount > 0 || $gowaOkCount > 0;

        return [
            'ok' => $anyOk,
            'http_status' => $anyOk ? 200 : 422,
            'error_message' => implode(' | ', $partialErrors) ?: 'Gagal memposting konten.',
            'tebar_dispatched' => $tebarDispatched,
            'tebar_post_id' => $tebarPostId,
            'aiograpi_results' => $aiograpiResults,
            'gowa_results' => $gowaResults,
            'partial_errors' => $partialErrors,
            'messages' => $messages,
        ];
    }

    /**
     * Validate media & format constraints for Aiograpi targets before immediate dispatch or scheduling.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, array<string, mixed>>  $aiograpiTargets
     */
    public function validateAiograpiTargets(array $payload, array $aiograpiTargets): ?string
    {
        if ($aiograpiTargets === []) {
            return null;
        }

        $localAssets = $this->resolveReferencedMediaAssets(
            (array) ($payload['media_asset_ids'] ?? []),
            (array) ($payload['media_ids'] ?? [])
        );

        if ($localAssets->isEmpty() || ! empty($payload['media_urls'])) {
            return 'Instagram melalui Aiograpi membutuhkan 1–10 file foto/video yang diunggah langsung atau dipilih dari Galeri (bukan URL eksternal).';
        }
        if ($localAssets->count() > 10) {
            return 'Instagram Carousel via Aiograpi maksimal 10 media per post.';
        }
        $hasStoryTarget = collect($aiograpiTargets)->contains(
            fn ($t) => strtolower((string) ($t['options']['format'] ?? 'feed')) === 'story'
        );
        if ($hasStoryTarget && $localAssets->count() !== 1) {
            return 'Instagram Story via Aiograpi wajib tepat 1 foto atau video.';
        }
        foreach ($localAssets as $aioAsset) {
            if (! is_string($aioAsset->disk_path) || $aioAsset->disk_path === '' || ! Storage::disk('local')->exists($aioAsset->disk_path)) {
                return 'Salah satu file media lokal tidak ditemukan di penyimpanan server untuk dikirim ke Aiograpi.';
            }
        }

        return null;
    }

    /**
     * Create a one-time scheduled job (`max_runs = 1`) for direct targets (Aiograpi IG / GOWA WA).
     *
     * @param  array<string, mixed>  $input
     * @return array{ok:bool, error?:string, schedule?:RecurringPostSchedule, run_result?:array<string,mixed>|null}
     */
    public function createOneTimeSchedule(
        array $input,
        string $scheduledAtRaw,
        ?User $user,
        ?string $sessionKey,
        ?string $workspaceId
    ): array {
        $raw = trim($scheduledAtRaw);
        if ($raw === '') {
            return ['ok' => false, 'error' => 'Tanggal dan jam jadwal terbit wajib diisi.'];
        }

        try {
            $startAtUtc = Carbon::parse($raw, 'Asia/Jakarta')->setTimezone(config('app.timezone', 'UTC'));
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Format tanggal dan jam jadwal terbit tidak valid.'];
        }

        $targets = is_array($input['targets'] ?? null) ? $input['targets'] : [];
        if ($targets === []) {
            return ['ok' => false, 'error' => 'Pilih minimal 1 akun tujuan.'];
        }

        $contentStr = trim((string) ($input['content'] ?? ''));
        $title = $contentStr !== ''
            ? Str::limit($contentStr, 90)
            : 'Jadwal 1x ('.count($targets).' akun)';

        $schedule = RecurringPostSchedule::query()->create([
            'workspace_id' => $workspaceId !== '' ? $workspaceId : null,
            'user_id' => $user?->id,
            'title' => $title,
            'content' => $contentStr !== '' ? $contentStr : null,
            'targets' => $targets,
            'media_ids' => array_values((array) ($input['media_ids'] ?? [])),
            'media_asset_ids' => array_values(array_map('intval', (array) ($input['media_asset_ids'] ?? []))),
            'media_urls' => array_values((array) ($input['media_urls'] ?? [])),
            'interval_minutes' => 0,
            'start_at' => $startAtUtc,
            'end_at' => null,
            'max_runs' => 1,
            'runs_count' => 0,
            'status' => RecurringPostSchedule::STATUS_ACTIVE,
            'next_run_at' => $startAtUtc,
        ]);

        $runResult = null;
        if ($startAtUtc->lessThanOrEqualTo(now())) {
            $runResult = $this->executeSchedule($schedule, $sessionKey, $user);
        }

        return [
            'ok' => true,
            'schedule' => $schedule->fresh(),
            'run_result' => $runResult,
        ];
    }

    /**
     * Create a new recurring schedule (for Status WA, Story IG, or multi-platform) and execute immediately if start_at <= now().
     *
     * @param  array<string, mixed>  $input
     * @return array{ok:bool, error?:string, schedule?:RecurringPostSchedule, run_result?:array<string,mixed>}
     */
    public function createSchedule(array $input, ?User $user, ?string $sessionKey, ?string $workspaceId): array
    {
        $rec = is_array($input['recurring'] ?? null) ? $input['recurring'] : [];
        $startRaw = trim((string) ($rec['start_at'] ?? ''));
        if ($startRaw === '') {
            return ['ok' => false, 'error' => 'Waktu Mulai jadwal berulang wajib diisi.'];
        }

        try {
            $startAtUtc = Carbon::parse($startRaw, 'Asia/Jakarta')->setTimezone(config('app.timezone', 'UTC'));
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Format waktu Mulai tidak valid.'];
        }

        $intervalVal = max(1, (int) ($rec['interval_value'] ?? 24));
        $intervalUnit = strtolower(trim((string) ($rec['interval_unit'] ?? 'hours')));
        $intervalMinutes = match ($intervalUnit) {
            'weeks', 'week', 'minggu' => $intervalVal * 7 * 1440,
            'days', 'day', 'hari' => $intervalVal * 1440,
            default => $intervalVal * 60,
        };
        if ($intervalMinutes < 60) {
            $intervalMinutes = 60; // minimum 1 hour cadence to protect WA & IG accounts
        }

        $limitType = strtolower(trim((string) ($rec['limit_type'] ?? 'max_runs')));
        $endAtUtc = null;
        $maxRuns = null;

        if (in_array($limitType, ['end_at', 'both'], true)) {
            $endRaw = trim((string) ($rec['end_at'] ?? ''));
            if ($endRaw === '') {
                return ['ok' => false, 'error' => 'Batas Akhir tanggal wajib diisi sesuai pilihan batas.'];
            }
            try {
                $endAtUtc = Carbon::parse($endRaw, 'Asia/Jakarta')->setTimezone(config('app.timezone', 'UTC'));
            } catch (Throwable) {
                return ['ok' => false, 'error' => 'Format Batas Akhir tanggal tidak valid.'];
            }
            if ($endAtUtc->lessThanOrEqualTo($startAtUtc)) {
                return ['ok' => false, 'error' => 'Batas Akhir harus lebih lambat daripada waktu Mulai.'];
            }
        }

        if (in_array($limitType, ['max_runs', 'both'], true)) {
            $maxRuns = (int) ($rec['max_runs'] ?? 0);
            if ($maxRuns < 1 || $maxRuns > 365) {
                return ['ok' => false, 'error' => 'Maksimal pengulangan harus antara 1 sampai 365 kali.'];
            }
        }

        if ($endAtUtc === null && $maxRuns === null) {
            return ['ok' => false, 'error' => 'Pilih minimal satu batas (Tanggal Berakhir atau Maksimal Pengulangan).'];
        }

        $targets = is_array($input['targets'] ?? null) ? $input['targets'] : [];
        if ($targets === []) {
            foreach ((array) ($input['account_ids'] ?? []) as $aid) {
                $targets[] = ['account_id' => (string) $aid];
            }
        }
        if ($targets === []) {
            return ['ok' => false, 'error' => 'Pilih minimal 1 akun tujuan.'];
        }

        $contentStr = trim((string) ($input['content'] ?? ''));
        $title = $contentStr !== ''
            ? Str::limit($contentStr, 90)
            : 'Jadwal Berulang ('.count($targets).' akun)';

        $schedule = RecurringPostSchedule::query()->create([
            'workspace_id' => $workspaceId !== '' ? $workspaceId : null,
            'user_id' => $user?->id,
            'title' => $title,
            'content' => $contentStr !== '' ? $contentStr : null,
            'targets' => $targets,
            'media_ids' => array_values((array) ($input['media_ids'] ?? [])),
            'media_asset_ids' => array_values(array_map('intval', (array) ($input['media_asset_ids'] ?? []))),
            'media_urls' => array_values((array) ($input['media_urls'] ?? [])),
            'interval_minutes' => $intervalMinutes,
            'start_at' => $startAtUtc,
            'end_at' => $endAtUtc,
            'max_runs' => $maxRuns,
            'runs_count' => 0,
            'status' => RecurringPostSchedule::STATUS_ACTIVE,
            'next_run_at' => $startAtUtc,
        ]);

        $runResult = null;
        if ($startAtUtc->lessThanOrEqualTo(now())) {
            $runResult = $this->executeSchedule($schedule, $sessionKey, $user);
        }

        return [
            'ok' => true,
            'schedule' => $schedule->fresh(),
            'run_result' => $runResult,
        ];
    }

    /**
     * Execute due recurring post schedules (invoked every minute by artisan command).
     *
     * @return array{processed:int, succeeded:int, failed:int, completed:int}
     */
    public function processDueSchedules(?Carbon $now = null): array
    {
        $now = $now ?? now();
        $summary = ['processed' => 0, 'succeeded' => 0, 'failed' => 0, 'completed' => 0];

        if (! RecurringPostSchedule::tableReady()) {
            return $summary;
        }

        $due = RecurringPostSchedule::query()
            ->where('status', RecurringPostSchedule::STATUS_ACTIVE)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', $now)
            ->orderBy('next_run_at')
            ->limit(25)
            ->get();

        foreach ($due as $schedule) {
            $res = $this->executeSchedule($schedule, null, $schedule->user);
            $summary['processed']++;
            if (! empty($res['ok'])) {
                $summary['succeeded']++;
            } else {
                $summary['failed']++;
            }
            if (($res['schedule_status'] ?? '') === RecurringPostSchedule::STATUS_COMPLETED) {
                $summary['completed']++;
            }
        }

        return $summary;
    }

    /**
     * Run a single occurrence for one schedule, record run log, and advance next_run_at/completed status.
     *
     * @return array<string, mixed>
     */
    public function executeSchedule(RecurringPostSchedule $schedule, ?string $sessionKey = null, ?User $user = null): array
    {
        $now = now();

        if ($schedule->max_runs !== null && $schedule->runs_count >= $schedule->max_runs) {
            $schedule->update(['status' => RecurringPostSchedule::STATUS_COMPLETED, 'next_run_at' => null]);

            return ['ok' => false, 'skipped' => true, 'schedule_status' => RecurringPostSchedule::STATUS_COMPLETED];
        }

        if ($schedule->end_at !== null && $now->greaterThan($schedule->end_at)) {
            $schedule->update(['status' => RecurringPostSchedule::STATUS_COMPLETED, 'next_run_at' => null]);

            return ['ok' => false, 'skipped' => true, 'schedule_status' => RecurringPostSchedule::STATUS_COMPLETED];
        }

        $payload = [
            'content' => (string) ($schedule->content ?? ''),
            'targets' => is_array($schedule->targets) ? $schedule->targets : [],
            'media_ids' => is_array($schedule->media_ids) ? $schedule->media_ids : [],
            'media_asset_ids' => is_array($schedule->media_asset_ids) ? $schedule->media_asset_ids : [],
            'media_urls' => is_array($schedule->media_urls) ? $schedule->media_urls : [],
        ];

        $dispatch = $this->dispatchPayload(
            $payload,
            null,
            $sessionKey,
            (string) ($schedule->workspace_id ?? ''),
            $user ?? $schedule->user
        );

        $newRunsCount = $schedule->runs_count + 1;
        $hasPartial = ! empty($dispatch['partial_errors']);
        $runStatus = ! $dispatch['ok'] ? 'failed' : ($hasPartial ? 'partial' : 'success');

        $intervalMinutes = max(15, (int) $schedule->interval_minutes);
        $nextCandidate = ($schedule->next_run_at ?? $schedule->start_at ?? $now)->copy()->addMinutes($intervalMinutes);
        while ($nextCandidate->lessThanOrEqualTo($now)) {
            $nextCandidate->addMinutes($intervalMinutes);
        }

        $reachedMax = $schedule->max_runs !== null && $newRunsCount >= $schedule->max_runs;
        $passedEnd = $schedule->end_at !== null && $nextCandidate->greaterThan($schedule->end_at);
        $nextStatus = ($reachedMax || $passedEnd)
            ? RecurringPostSchedule::STATUS_COMPLETED
            : RecurringPostSchedule::STATUS_ACTIVE;

        $summaryText = $dispatch['ok']
            ? implode(' ', $dispatch['messages']) ?: 'Jadwal berulang dieksekusi (#'.$newRunsCount.').'
            : $dispatch['error_message'];

        if (RecurringPostRun::tableReady()) {
            RecurringPostRun::query()->create([
                'schedule_id' => $schedule->id,
                'workspace_id' => $schedule->workspace_id,
                'status' => $runStatus,
                'summary' => Str::limit($summaryText, 250),
                'error_message' => ! empty($dispatch['partial_errors']) ? implode(' | ', $dispatch['partial_errors']) : (! $dispatch['ok'] ? $dispatch['error_message'] : null),
                'results' => [
                    'tebar_dispatched' => $dispatch['tebar_dispatched'],
                    'tebar_post_id' => $dispatch['tebar_post_id'],
                    'aiograpi_results' => $dispatch['aiograpi_results'],
                    'gowa_results' => $dispatch['gowa_results'],
                ],
                'executed_at' => $now,
            ]);
        }

        $schedule->update([
            'runs_count' => $newRunsCount,
            'status' => $nextStatus,
            'next_run_at' => $nextStatus === RecurringPostSchedule::STATUS_COMPLETED ? null : $nextCandidate,
            'last_run_at' => $now,
            'last_status' => $runStatus,
            'last_error' => ! empty($dispatch['partial_errors']) ? implode(' | ', $dispatch['partial_errors']) : (! $dispatch['ok'] ? $dispatch['error_message'] : null),
        ]);

        return array_merge($dispatch, [
            'runs_count' => $newRunsCount,
            'schedule_status' => $nextStatus,
            'next_run_at' => $schedule->next_run_at?->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeSchedule(RecurringPostSchedule $s): array
    {
        return [
            'id' => (int) $s->id,
            'title' => (string) ($s->title ?: 'Jadwal Berulang #'.$s->id),
            'content' => (string) ($s->content ?? ''),
            'targets_count' => is_array($s->targets) ? count($s->targets) : 0,
            'interval_minutes' => (int) $s->interval_minutes,
            'interval_label' => $s->intervalHumanLabel(),
            'start_wib' => $s->start_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
            'end_wib' => $s->end_at ? $s->end_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
            'max_runs' => $s->max_runs,
            'runs_count' => (int) $s->runs_count,
            'status' => (string) $s->status,
            'next_run_wib' => $s->next_run_at ? $s->next_run_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
            'last_run_wib' => $s->last_run_at ? $s->last_run_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
            'last_status' => $s->last_status,
            'last_error' => $s->last_error,
        ];
    }

    /**
     * @param  array<int, mixed>  $mediaAssetIds
     * @param  array<int, mixed>  $mediaIds
     * @return Collection<int, MediaAsset>
     */
    private function resolveReferencedMediaAssets(array $mediaAssetIds, array $mediaIds): Collection
    {
        if (! Schema::hasTable('media_assets')) {
            return collect();
        }

        $ids = array_values(array_filter(array_map('intval', $mediaAssetIds), fn ($id) => $id > 0));
        $tebarIds = [];

        foreach ($mediaIds as $mid) {
            $str = trim((string) $mid);
            if ($str === '') {
                continue;
            }
            if (preg_match('/^local:(\d+)$/', $str, $m)) {
                $ids[] = (int) $m[1];
            } else {
                $tebarIds[] = $str;
            }
        }

        $ids = array_values(array_unique($ids));
        if ($ids === [] && $tebarIds === []) {
            return collect();
        }

        $assets = MediaAsset::query()
            ->when($ids !== [] && $tebarIds !== [], fn ($q) => $q->whereIn('id', $ids)->orWhereIn('tebar_media_id', $tebarIds))
            ->when($ids !== [] && $tebarIds === [], fn ($q) => $q->whereIn('id', $ids))
            ->when($ids === [] && $tebarIds !== [], fn ($q) => $q->whereIn('tebar_media_id', $tebarIds))
            ->get();

        $idOrder = array_flip($ids);
        $tebarOrder = array_flip($tebarIds);

        return $assets->sortBy(function (MediaAsset $a) use ($idOrder, $tebarOrder): int {
            if (isset($idOrder[$a->id])) {
                return (int) $idOrder[$a->id];
            }
            if ($a->tebar_media_id && isset($tebarOrder[$a->tebar_media_id])) {
                return 100000 + (int) $tebarOrder[$a->tebar_media_id];
            }

            return 200000 + (int) $a->id;
        })->values();
    }

    /**
     * @param  array<string, mixed>|null  $accInfo
     */
    private function resolveAiograpiConnectionForTarget(string $accountId, ?array $accInfo, ?string $workspaceId, ?User $user = null): ?InstagramConnection
    {
        if (! InstagramConnection::tableReady()) {
            return null;
        }

        $authUser = $user ?? Auth::user();
        $connId = null;

        if (preg_match('/^ig_priv:(\d+)$/', $accountId, $m)) {
            $connId = (int) $m[1];
        } elseif (! empty($accInfo['aiograpi_connection_id'])) {
            $connId = (int) $accInfo['aiograpi_connection_id'];
        }

        if ($connId !== null && $connId > 0) {
            return InstagramConnection::query()
                ->accessibleBy($authUser, $workspaceId)
                ->whereKey($connId)
                ->first();
        }

        return InstagramConnection::query()
            ->accessibleBy($authUser, $workspaceId)
            ->where('tebar_account_id', $accountId)
            ->first();
    }

    /**
     * @param  array<string, mixed>|null  $accInfo
     * @return array{0: ?WhatsappConnection, 1: string}
     */
    private function resolveWhatsappTarget(string $accountId, ?array $accInfo, ?string $workspaceId, ?User $user = null): array
    {
        if (! WhatsappConnection::tableReady()) {
            return [null, 'status@broadcast'];
        }

        $authUser = $user ?? Auth::user();
        $connId = null;
        $targetJid = 'status@broadcast';

        if (preg_match('/^wa_nl:(\d+):(.+)$/', $accountId, $m)) {
            $connId = (int) $m[1];
            $targetJid = trim($m[2]);
        } elseif (preg_match('/^wa:(\d+)$/', $accountId, $m)) {
            $connId = (int) $m[1];
        } elseif (! empty($accInfo['wa_connection_id'])) {
            $connId = (int) $accInfo['wa_connection_id'];
        }

        if (! $connId || $connId <= 0) {
            return [null, $targetJid];
        }

        $conn = WhatsappConnection::query()
            ->accessibleBy($authUser, $workspaceId)
            ->whereKey($connId)
            ->first();

        return [$conn, $targetJid];
    }

    /**
     * @return array<string, mixed>
     */
    private function errorResult(string $message, int $httpStatus = 422): array
    {
        return [
            'ok' => false,
            'http_status' => $httpStatus,
            'error_message' => $message,
            'tebar_dispatched' => false,
            'tebar_post_id' => '',
            'aiograpi_results' => [],
            'gowa_results' => [],
            'partial_errors' => [$message],
            'messages' => [],
        ];
    }
}
