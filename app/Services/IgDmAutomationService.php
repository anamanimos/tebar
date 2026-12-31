<?php

namespace App\Services;

use App\Models\IgAutomationLog;
use App\Models\IgDmCampaign;
use App\Models\IgDmOptout;
use App\Models\IgDmTarget;
use App\Models\IgDmTargetGroup;
use App\Models\IgDmTargetGroupItem;
use App\Models\InstagramConnection;
use App\Models\User;
use App\Models\WaTemplate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class IgDmAutomationService
{
    /**
     * Supported Aiograpi target discovery sources and human-friendly labels.
     * Keys must stay <= 40 chars to fit `ig_dm_target_groups.search_source`.
     *
     * @var array<string, string>
     */
    public const TARGET_SEARCH_SOURCES = [
        'search_users' => 'Cari User (Nama / Username)',
        'hashtag_recent' => 'Hashtag Terbaru (#tag)',
        'hashtag_top' => 'Hashtag Teratas (#tag)',
        'media_search' => 'Cari Post / Reels (Keyword)',
        'location_top' => 'Lokasi / Tempat Teratas',
        'location_recent' => 'Lokasi / Tempat Terbaru',
        'post_likers' => 'User yang Like Postingan (URL / ID)',
        'post_comments' => 'Komentator Postingan (URL / ID)',
        'user_followers' => 'Followers Akun (@username / URL)',
        'user_following' => 'Following Akun (@username / URL)',
    ];

    public const FATAL_ERROR_MARKERS = [
        'AccountSuspended',
        'suspended',
        'challenge_required',
        'ChallengeRequired',
        'checkpoint_required',
        'CheckpointRequired',
        'FeedbackRequired',
        'feedback_required',
        'LoginRequired',
        'login_required',
        'ConsentRequired',
        'TwoFactorRequired',
        'Please wait a few minutes',
        'spam',
        'rate limit',
        '429',
        '403',
        '401',
    ];

    public function __construct(
        private readonly AiograpiService $aiograpi,
    ) {}

    /**
     * List ONLY active Instagram connections powered by Aiograpi (never Tebar-only accounts).
     *
     * @return Collection<int, InstagramConnection>
     */
    public function listEligibleAiograpiSenders(?User $user, ?string $workspaceId = null): Collection
    {
        if (! InstagramConnection::tableReady()) {
            return collect();
        }

        $query = InstagramConnection::query()
            ->accessibleBy($user, $workspaceId)
            ->where('status', 'active');

        if (Schema::hasColumn('instagram_connections', 'cooldown_until')) {
            $query->where(function ($q): void {
                $q->whereNull('cooldown_until')
                    ->orWhere('cooldown_until', '<=', now());
            });
        }

        return $query
            ->orderByDesc('connected_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Validate that a chosen connection ID belongs to an active Aiograpi InstagramConnection accessible by user.
     */
    public function requireEligibleSender(int $connectionId, ?User $user, ?string $workspaceId = null): InstagramConnection
    {
        $conn = InstagramConnection::query()
            ->accessibleBy($user, $workspaceId)
            ->whereKey($connectionId)
            ->first();

        if (! $conn) {
            throw new RuntimeException('Akun pengirim tidak ditemukan atau hanya terkoneksi via Tebar API. DM hanya bisa menggunakan akun Instagram Aiograpi.');
        }

        $handle = '@'.($conn->username ?: $conn->session_name);

        if (
            Schema::hasColumn('instagram_connections', 'cooldown_until')
            && $conn->cooldown_until
            && $conn->cooldown_until->isFuture()
        ) {
            $untilWib = $conn->cooldown_until->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
            $classified = AiograpiService::classifyRestriction($conn->suspended_reason ?: $conn->last_error);
            $guide = $classified['guide'] ?? 'Verifikasi akun lewat aplikasi Instagram resmi di HP, pasang Proxy Residential/Mobile di halaman Akun, lalu hubungkan ulang via Session ID / JSON.';

            throw new RuntimeException("Akun Aiograpi {$handle} sedang dikarantina otomatis hingga {$untilWib} demi mencegah blokir permanen. {$guide}");
        }

        if ($conn->status !== 'active') {
            $classified = AiograpiService::classifyRestriction($conn->suspended_reason ?: $conn->last_error);
            if ($classified) {
                throw new RuntimeException("Akun Aiograpi {$handle} tidak aktif ({$classified['short']}). {$classified['guide']}");
            }

            throw new RuntimeException("Akun Aiograpi {$handle} tidak aktif. Silakan pulihkan di aplikasi IG lalu Sync Sesi atau import Session JSON di halaman Akun.");
        }

        return $conn;
    }

    /**
     * Search Instagram candidate accounts across Aiograpi endpoints (users, hashtags, media search, locations, likers, comments, followers/following).
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchCandidates(
        InstagramConnection $conn,
        string $keyword,
        string $source = 'search_users',
        int $limit = 30,
        ?string $workspaceId = null
    ): array {
        return $this->searchCandidatesWithMeta($conn, $keyword, $source, $limit, $workspaceId)['candidates'];
    }

    /**
     * Search Instagram candidate accounts and return both curated candidates and optional resolution metadata.
     *
     * @return array{candidates: array<int, array<string, mixed>>, resolved_note: string|null}
     */
    public function searchCandidatesWithMeta(
        InstagramConnection $conn,
        string $keyword,
        string $source = 'search_users',
        int $limit = 30,
        ?string $workspaceId = null
    ): array {
        if ($conn->status !== 'active') {
            throw new RuntimeException('Akun pencari Aiograpi tidak aktif.');
        }

        $cleanKeyword = trim($keyword);
        if ($cleanKeyword === '') {
            throw new RuntimeException('Input pencarian wajib diisi.');
        }

        $limit = max(5, min(60, $limit));
        $cleanTag = ltrim($cleanKeyword, '#@');
        $cleanTag = preg_replace('/\s+/', '', $cleanTag) ?? $cleanTag;

        $resolvedNote = null;
        $rawItems = [];
        $itemKind = 'user'; // 'user' | 'media_user' | 'comment_user'
        $sourceLabel = 'search:'.$cleanKeyword;

        switch ($source) {
            case 'hashtag_recent':
            case 'hashtag_top':
                $method = $source === 'hashtag_recent' ? 'hashtag_medias_recent' : 'hashtag_medias_top';
                $tag = $cleanTag !== '' ? $cleanTag : $cleanKeyword;
                $raw = $this->callAiograpiOrFail($conn, $method, [], [
                    'name' => $tag,
                    'amount' => min(40, max(12, $limit)),
                ], 'Pencarian hashtag via Aiograpi gagal.');
                $rawItems = is_array($raw) ? $raw : [];
                $itemKind = 'media_user';
                $sourceLabel = 'hashtag:#'.$tag;
                $resolvedNote = "Hashtag: #{$tag}";
                break;

            case 'media_search':
                $raw = $this->callAiograpiOrFail($conn, 'media_search', [], [
                    'query' => $cleanKeyword,
                    'amount' => min(40, max(12, $limit)),
                ], 'Pencarian postingan via Aiograpi gagal.');
                $rawItems = is_array($raw) ? $raw : [];
                $itemKind = 'media_user';
                $sourceLabel = 'media:'.$cleanKeyword;
                $resolvedNote = "Pencarian Konten: {$cleanKeyword}";
                break;

            case 'location_top':
            case 'location_recent':
                [$locPk, $locName] = $this->resolveLocationPk($conn, $cleanKeyword);
                $method = $source === 'location_recent' ? 'location_medias_recent' : 'location_medias_top';
                $raw = $this->callAiograpiOrFail($conn, $method, [], [
                    'location_pk' => (string) $locPk,
                    'amount' => min(40, max(12, $limit)),
                ], 'Gagal mengambil postingan dari lokasi tersebut.');
                $rawItems = is_array($raw) ? $raw : [];
                $itemKind = 'media_user';
                $sourceLabel = 'location:'.$locName;
                $resolvedNote = "Lokasi: {$locName} (ID: {$locPk})";
                break;

            case 'post_likers':
                $mediaPk = $this->resolveMediaPk($conn, $cleanKeyword);
                $purePk = explode('_', $mediaPk)[0];
                $res = $this->aiograpi->callMethod('media_likers_gql', $conn->session_name, [], [
                    'media_pk' => $purePk,
                    'amount' => min(60, max(20, $limit)),
                ], true, $conn->proxy);

                $raw = ($res['ok'] ?? false) ? ($res['result'] ?? []) : null;
                if (! is_array($raw) || $raw === []) {
                    $raw = $this->callAiograpiOrFail($conn, 'media_likers', [], [
                        'media_id' => $mediaPk,
                    ], 'Gagal mengambil daftar likers postingan.');
                }
                $rawItems = is_array($raw) ? $raw : [];
                $itemKind = 'user';
                $sourceLabel = 'likers:'.$purePk;
                $resolvedNote = "Likers Postingan (Media PK: {$purePk})";
                break;

            case 'post_comments':
                $mediaPk = $this->resolveMediaPk($conn, $cleanKeyword);
                $raw = $this->callAiograpiOrFail($conn, 'media_comments', [], [
                    'media_id' => $mediaPk,
                    'amount' => min(60, max(20, $limit)),
                ], 'Gagal mengambil komentar postingan.');
                $rawItems = is_array($raw) ? $raw : [];
                $itemKind = 'comment_user';
                $sourceLabel = 'comments:'.explode('_', $mediaPk)[0];
                $resolvedNote = "Komentator Postingan (Media ID: {$mediaPk})";
                break;

            case 'user_followers':
            case 'user_following':
                [$targetUid, $targetHandle] = $this->resolveTargetAccountId($conn, $cleanKeyword);
                $method = $source === 'user_following' ? 'user_following' : 'user_followers';
                $raw = $this->callAiograpiOrFail($conn, $method, [], [
                    'user_id' => (string) $targetUid,
                    'amount' => min(60, max(20, $limit)),
                ], 'Gagal mengambil daftar '.($source === 'user_following' ? 'following' : 'followers').' akun.');
                $rawItems = is_array($raw) ? $raw : [];
                $itemKind = 'user';
                $sourceLabel = ($source === 'user_following' ? 'following:@' : 'followers:@').$targetHandle;
                $resolvedNote = ($source === 'user_following' ? 'Following' : 'Followers')." @{$targetHandle} (ID: {$targetUid})";
                break;

            case 'search_users':
            default:
                $raw = $this->callAiograpiOrFail($conn, 'search_users', [], [
                    'query' => $cleanKeyword,
                ], 'Pencarian Instagram via Aiograpi gagal.');
                $rawItems = is_array($raw) ? $raw : [];
                $itemKind = 'user';
                $sourceLabel = 'search:'.$cleanKeyword;
                break;
        }

        $candidates = [];
        $seenIds = [];

        foreach ($rawItems as $itemKey => $item) {
            if (! is_array($item)) {
                continue;
            }

            $userObj = match ($itemKind) {
                'media_user', 'comment_user' => is_array($item['user'] ?? null) ? $item['user'] : [],
                default => $item,
            };

            $igId = trim((string) ($userObj['pk'] ?? $userObj['id'] ?? (is_numeric((string) $itemKey) && $itemKind === 'user' ? (string) $itemKey : '')));
            $username = ltrim(trim((string) ($userObj['username'] ?? '')), '@');
            if ($igId === '' || $username === '' || isset($seenIds[$igId])) {
                continue;
            }

            // Skip self-account
            if ($conn->ig_user_id !== null && $conn->ig_user_id !== '' && $igId === (string) $conn->ig_user_id) {
                continue;
            }

            $bio = trim((string) ($userObj['biography'] ?? ''));
            if ($bio === '' && $itemKind === 'comment_user' && ! empty($item['text'])) {
                $bio = 'Komentar: '.trim((string) $item['text']);
            } elseif ($bio === '' && $itemKind === 'media_user' && ! empty($item['caption_text'])) {
                $bio = 'Post: '.mb_substr(trim((string) $item['caption_text']), 0, 140);
            }

            $seenIds[$igId] = true;
            $candidates[] = [
                'ig_user_id' => $igId,
                'username' => $username,
                'full_name' => trim((string) ($userObj['full_name'] ?? '')) ?: $username,
                'avatar_url' => trim((string) ($userObj['profile_pic_url'] ?? $userObj['profile_pic_url_hd'] ?? '')) ?: null,
                'biography' => $bio !== '' ? $bio : null,
                'follower_count' => isset($userObj['follower_count']) ? (int) $userObj['follower_count'] : null,
                'is_private' => (bool) ($userObj['is_private'] ?? false),
                'is_verified' => (bool) ($userObj['is_verified'] ?? false),
                'source_label' => $sourceLabel,
            ];

            if (count($candidates) >= $limit) {
                break;
            }
        }

        // Annotate previous DM history for this sender/session & opt-outs in this workspace
        $igIds = array_column($candidates, 'ig_user_id');
        $sentHistory = [];
        if ($igIds !== [] && IgDmTarget::tableReady()) {
            $rows = IgDmTarget::query()
                ->where('sender_connection_id', $conn->id)
                ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->whereIn('ig_user_id', $igIds)
                ->where('status', 'sent')
                ->orderByDesc('sent_at')
                ->get(['ig_user_id', 'sent_at']);
            foreach ($rows as $row) {
                if (! isset($sentHistory[$row->ig_user_id])) {
                    $sentHistory[$row->ig_user_id] = optional($row->sent_at)?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
                }
            }
        }
        if ($igIds !== [] && IgAutomationLog::tableReady()) {
            $logRows = IgAutomationLog::query()
                ->where('instagram_connection_id', $conn->id)
                ->where('event_type', 'follower.new')
                ->where('status', 'sent')
                ->whereIn('actor_ig_user_id', $igIds)
                ->orderByDesc('executed_at')
                ->get(['actor_ig_user_id', 'executed_at']);
            foreach ($logRows as $row) {
                if ($row->actor_ig_user_id && ! isset($sentHistory[$row->actor_ig_user_id])) {
                    $sentHistory[$row->actor_ig_user_id] = optional($row->executed_at)?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
                }
            }
        }

        $optouts = [];
        if ($igIds !== [] && IgDmOptout::tableReady()) {
            $optouts = IgDmOptout::query()
                ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->whereIn('ig_user_id', $igIds)
                ->pluck('reason', 'ig_user_id')
                ->all();
        }

        $annotated = array_map(function (array $c) use ($sentHistory, $optouts): array {
            $id = $c['ig_user_id'];
            $alreadySent = isset($sentHistory[$id]);
            $isOptedOut = array_key_exists($id, $optouts);
            $c['already_sent_before'] = $alreadySent;
            $c['last_sent_at_label'] = $sentHistory[$id] ?? null;
            $c['is_opted_out'] = $isOptedOut;
            $c['optout_reason'] = $isOptedOut ? ($optouts[$id] ?: 'Daftar abaikan') : null;
            $c['default_selected'] = ! $alreadySent && ! $isOptedOut && ! $c['is_private'];

            return $c;
        }, $candidates);

        return [
            'candidates' => $annotated,
            'resolved_note' => $resolvedNote,
        ];
    }

    /**
     * Call Aiograpi universal dispatcher method or throw RuntimeException (triggering quarantine on fatal errors).
     *
     * @param  array<int, mixed>  $args
     * @param  array<string, mixed>  $kwargs
     */
    private function callAiograpiOrFail(
        InstagramConnection $conn,
        string $method,
        array $args = [],
        array $kwargs = [],
        string $fallbackError = 'Permintaan Aiograpi gagal.'
    ): mixed {
        $res = $this->aiograpi->callMethod($method, $conn->session_name, $args, $kwargs, true, $conn->proxy);
        if (! ($res['ok'] ?? false)) {
            $errMsg = (string) ($res['message'] ?? $fallbackError);
            if ($this->isFatalCircuitBreakerError($errMsg)) {
                $errMsg = $this->quarantineSenderOnFatalError($conn, $errMsg);
            }

            throw new RuntimeException($errMsg);
        }

        return $res['result'] ?? null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveLocationPk(InstagramConnection $conn, string $input): array
    {
        $clean = trim($input);
        if (ctype_digit($clean)) {
            return [$clean, 'Lokasi #'.$clean];
        }

        $raw = $this->callAiograpiOrFail($conn, 'location_search_name', [], [
            'name' => $clean,
        ], 'Pencarian lokasi Instagram gagal.');

        $locs = is_array($raw) ? array_values($raw) : [];
        if ($locs === [] || ! is_array($locs[0] ?? null)) {
            throw new RuntimeException("Lokasi \"{$clean}\" tidak ditemukan di Instagram.");
        }

        $first = $locs[0];
        $pk = trim((string) ($first['pk'] ?? $first['external_id'] ?? $first['id'] ?? ''));
        $name = trim((string) ($first['name'] ?? $clean)) ?: $clean;
        if ($pk === '') {
            throw new RuntimeException("ID lokasi untuk \"{$clean}\" tidak tersedia.");
        }

        return [$pk, $name];
    }

    private function resolveMediaPk(InstagramConnection $conn, string $input): string
    {
        $clean = trim($input);
        if (preg_match('/^\d+(?:_\d+)?$/', $clean) === 1) {
            return $clean;
        }

        if (str_contains($clean, 'instagram.com')) {
            $raw = $this->callAiograpiOrFail($conn, 'media_pk_from_url', [$clean], [], 'Gagal membaca URL postingan Instagram.');
            $pk = is_array($raw) ? trim((string) ($raw['pk'] ?? $raw['media_pk'] ?? '')) : trim((string) $raw);
            if ($pk !== '') {
                return $pk;
            }
        }

        throw new RuntimeException('Masukkan URL postingan/Reels Instagram yang valid (cth: https://www.instagram.com/p/.../) atau Media ID.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveTargetAccountId(InstagramConnection $conn, string $input): array
    {
        $clean = trim($input);
        if (ctype_digit($clean)) {
            return [$clean, $clean];
        }

        $username = $clean;
        if (preg_match('#(?:https?://)?(?:www\.)?instagram\.com/([^/?\#]+)#i', $clean, $m)) {
            $username = $m[1];
        }
        $username = ltrim(trim($username), '@/');
        $username = explode('?', $username)[0];
        $username = explode('/', $username)[0];

        if ($username === '' || preg_match('/^[a-zA-Z0-9._]{1,30}$/', $username) !== 1) {
            throw new RuntimeException('Masukkan @username atau URL profil Instagram yang valid.');
        }

        $raw = $this->callAiograpiOrFail($conn, 'user_info_by_username', [], [
            'username' => $username,
            'use_cache' => true,
        ], 'Akun @'.$username.' tidak ditemukan.');

        $info = is_array($raw) ? $raw : [];
        $uid = trim((string) ($info['pk'] ?? $info['id'] ?? ''));
        $handle = ltrim(trim((string) ($info['username'] ?? $username)), '@') ?: $username;
        if ($uid === '') {
            throw new RuntimeException("ID akun Instagram @{$username} tidak ditemukan.");
        }

        return [$uid, $handle];
    }

    /**
     * Evaluate hourly, daily, and quiet-hours constraints for a sender account.
     *
     * @return array{allowed: bool, sent_last_hour: int, sent_today: int, reason: string|null, next_available_at: Carbon|null}
     */
    public function calculateSenderRateState(InstagramConnection $sender, IgDmCampaign $campaign): array
    {
        $nowUtc = now();
        $nowWib = Carbon::now('Asia/Jakarta');
        $startOfTodayUtc = $nowWib->copy()->startOfDay()->utc();

        $sentLastHour = IgDmTarget::query()
            ->where('sender_connection_id', $sender->id)
            ->where('status', 'sent')
            ->where('sent_at', '>=', $nowUtc->copy()->subHour())
            ->count();

        $sentToday = IgDmTarget::query()
            ->where('sender_connection_id', $sender->id)
            ->where('status', 'sent')
            ->where('sent_at', '>=', $startOfTodayUtc)
            ->count();

        $hourlyLimit = max(1, (int) $campaign->hourly_limit);
        $dailyLimit = max(1, (int) $campaign->daily_limit);

        // 1. Check quiet / active hours window in WIB
        $startStr = trim((string) ($campaign->active_hours_start ?? ''));
        $endStr = trim((string) ($campaign->active_hours_end ?? ''));
        if ($startStr !== '' && $endStr !== '' && preg_match('/^\d{2}:\d{2}$/', $startStr) && preg_match('/^\d{2}:\d{2}$/', $endStr)) {
            $todayStart = Carbon::createFromFormat('Y-m-d H:i', $nowWib->format('Y-m-d').' '.$startStr, 'Asia/Jakarta');
            $todayEnd = Carbon::createFromFormat('Y-m-d H:i', $nowWib->format('Y-m-d').' '.$endStr, 'Asia/Jakarta');
            if ($todayEnd->lessThanOrEqualTo($todayStart)) {
                $todayEnd->addDay();
            }

            if ($nowWib->lt($todayStart) || $nowWib->gt($todayEnd)) {
                $nextStart = $nowWib->lt($todayStart) ? $todayStart : $todayStart->copy()->addDay();

                return [
                    'allowed' => false,
                    'sent_last_hour' => $sentLastHour,
                    'sent_today' => $sentToday,
                    'reason' => "Di luar jam aktif ({$startStr}–{$endStr} WIB).",
                    'next_available_at' => $nextStart->utc()->addSeconds(random_int(5, 45)),
                ];
            }
        }

        // 2. Check daily limit
        if ($sentToday >= $dailyLimit) {
            $nextMorning = $nowWib->copy()->addDay()->setTimeFromTimeString($startStr !== '' ? $startStr : '08:00');

            return [
                'allowed' => false,
                'sent_last_hour' => $sentLastHour,
                'sent_today' => $sentToday,
                'reason' => "Batas harian tercapai ({$sentToday}/{$dailyLimit} DM hari ini).",
                'next_available_at' => $nextMorning->utc()->addSeconds(random_int(15, 90)),
            ];
        }

        // 3. Check hourly limit
        if ($sentLastHour >= $hourlyLimit) {
            $oldestInWindow = IgDmTarget::query()
                ->where('sender_connection_id', $sender->id)
                ->where('status', 'sent')
                ->where('sent_at', '>=', $nowUtc->copy()->subHour())
                ->orderBy('sent_at')
                ->first();

            $resumeAt = $oldestInWindow?->sent_at
                ? $oldestInWindow->sent_at->copy()->addHour()->addSeconds(random_int(10, 40))
                : $nowUtc->copy()->addMinutes(10);

            return [
                'allowed' => false,
                'sent_last_hour' => $sentLastHour,
                'sent_today' => $sentToday,
                'reason' => "Batas per jam tercapai ({$sentLastHour}/{$hourlyLimit} DM dalam 1 jam terakhir).",
                'next_available_at' => $resumeAt,
            ];
        }

        return [
            'allowed' => true,
            'sent_last_hour' => $sentLastHour,
            'sent_today' => $sentToday,
            'reason' => null,
            'next_available_at' => null,
        ];
    }

    /**
     * Pick and render next variant message for the target using round-robin rolling.
     *
     * @return array{index: int, text: string}
     */
    public function renderNextMessage(IgDmCampaign $campaign, IgDmTarget $target): array
    {
        $rawTemplate = null;
        $variantIdx = 0;

        if ($campaign->wa_template_id && WaTemplate::tableReady()) {
            $tpl = $campaign->template()->first();
            if ($tpl instanceof WaTemplate) {
                $rolled = $tpl->rollNext();
                if ($rolled !== null) {
                    $rawTemplate = $rolled['text'];
                    $variantIdx = $rolled['index'];
                }
            }
        }

        if ($rawTemplate === null) {
            $variants = array_values(array_filter(
                is_array($campaign->message_variants) ? $campaign->message_variants : [],
                fn ($v) => is_string($v) && trim($v) !== ''
            ));
            if ($variants === []) {
                throw new RuntimeException('Campaign belum memiliki template atau teks DM.');
            }
            $variantIdx = ((int) $campaign->last_variant_index + 1) % count($variants);
            $rawTemplate = $variants[$variantIdx];
            $campaign->update(['last_variant_index' => $variantIdx]);
        }

        $displayName = trim((string) ($target->full_name ?: $target->username));
        $normalizedTpl = str_ireplace(['@{{username}}', '@{{ username }}'], '{{username}}', $rawTemplate);
        $rendered = WaTemplate::renderText($normalizedTpl, [
            'nama' => $displayName,
            'name' => $displayName,
            'full_name' => $displayName,
            'username' => '@'.ltrim((string) $target->username, '@'),
            'handle' => ltrim((string) $target->username, '@'),
            'keyword' => (string) ($campaign->keyword ?? ''),
        ]);

        return [
            'index' => $variantIdx,
            'text' => $rendered,
        ];
    }

    /**
     * Process all due running campaigns (invoked every minute by scheduler).
     *
     * @return array{processed_campaigns: int, sent: int, skipped: int, failed: int, paused: int}
     */
    public function processDueCampaigns(): array
    {
        $summary = [
            'processed_campaigns' => 0,
            'sent' => 0,
            'skipped' => 0,
            'failed' => 0,
            'paused' => 0,
        ];

        if (! IgDmCampaign::tableReady() || ! IgDmTarget::tableReady()) {
            return $summary;
        }

        $campaigns = IgDmCampaign::query()
            ->where('status', 'running')
            ->where(function ($q): void {
                $q->whereNull('next_run_at')
                    ->orWhere('next_run_at', '<=', now());
            })
            ->orderBy('next_run_at')
            ->limit(15)
            ->get();

        foreach ($campaigns as $campaign) {
            $summary['processed_campaigns']++;
            $res = $this->processSingleStep($campaign, false);
            $summary['sent'] += $res['sent'];
            $summary['skipped'] += $res['skipped'];
            $summary['failed'] += $res['failed'];
            if ($res['paused']) {
                $summary['paused']++;
            }
        }

        return $summary;
    }

    /**
     * Execute one DM step for a campaign (skipping duplicates/optouts immediately until 1 send or rate-limit wait).
     *
     * @return array{status: string, message: string, sent: int, skipped: int, failed: int, paused: bool}
     */
    public function processSingleStep(IgDmCampaign $campaign, bool $ignoreNextRunAt = false): array
    {
        $result = ['status' => 'idle', 'message' => '', 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'paused' => false];

        if (! $ignoreNextRunAt && $campaign->next_run_at !== null && $campaign->next_run_at->gt(now())) {
            return [
                'status' => 'waiting_delay',
                'message' => 'Menunggu jadwal berikutnya pada '.$campaign->next_run_at->setTimezone('Asia/Jakarta')->format('H:i:s').' WIB.',
                'sent' => 0,
                'skipped' => 0,
                'failed' => 0,
                'paused' => false,
            ];
        }

        /** @var InstagramConnection|null $sender */
        $sender = $campaign->senderConnection()->first();
        if (! $sender || $sender->status !== 'active') {
            $reason = 'Akun Aiograpi pengirim tidak aktif atau terputus.';
            $campaign->update([
                'status' => 'error_paused',
                'pause_reason' => $reason,
                'next_run_at' => null,
            ]);

            return ['status' => 'error_paused', 'message' => $reason, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'paused' => true];
        }

        // Resolve next eligible selected target (handle skips immediately without wasting a cycle)
        $target = null;
        while (true) {
            /** @var IgDmTarget|null $candidate */
            $candidate = $campaign->targets()
                ->where('is_selected', true)
                ->whereIn('status', ['pending', 'queued'])
                ->orderBy('id')
                ->first();

            if (! $candidate) {
                $campaign->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'next_run_at' => null,
                    'pause_reason' => null,
                ]);

                return [
                    'status' => 'completed',
                    'message' => 'Semua target terpilih telah selesai diproses.',
                    'sent' => $result['sent'],
                    'skipped' => $result['skipped'],
                    'failed' => $result['failed'],
                    'paused' => false,
                ];
            }

            if ($this->shouldSkipTarget($campaign, $candidate)) {
                $candidate->update([
                    'status' => 'skipped',
                    'error_message' => 'Dilewati (sudah pernah di-DM oleh akun/sesi pengirim ini atau ada di daftar abaikan).',
                ]);
                $result['skipped']++;
                continue;
            }

            $target = $candidate;
            break;
        }

        // Enforce hourly, daily, and quiet-hours safety limits
        $rate = $this->calculateSenderRateState($sender, $campaign);
        if (! $rate['allowed']) {
            $campaign->update([
                'next_run_at' => $rate['next_available_at'] ?? now()->addMinutes(5),
                'pause_reason' => $rate['reason'],
            ]);

            return [
                'status' => 'rate_limited',
                'message' => (string) $rate['reason'],
                'sent' => 0,
                'skipped' => $result['skipped'],
                'failed' => 0,
                'paused' => false,
            ];
        }

        // Render round-robin variant text first
        $rendered = $this->renderNextMessage($campaign, $target);

        $minDelay = max(15, (int) $campaign->delay_min_seconds);
        $maxDelay = max($minDelay, (int) $campaign->delay_max_seconds);
        $nextDelay = random_int($minDelay, $maxDelay);

        // If target came from Chrome Extension / Bulk Paste without numeric ig_user_id, resolve it lazily now
        $idRes = $this->resolvePendingTargetNumericId($sender, $target, $campaign);
        if (! $idRes['ok']) {
            $errMsg = (string) ($idRes['error'] ?? 'Gagal mendapatkan ID numerik akun Instagram target.');
            $target->update([
                'status' => 'failed',
                'sender_connection_id' => $sender->id,
                'rendered_message' => $rendered['text'],
                'variant_index' => $rendered['index'],
                'error_message' => $errMsg,
            ]);
            if ($idRes['paused']) {
                return [
                    'status' => 'error_paused',
                    'message' => $errMsg,
                    'sent' => 0,
                    'skipped' => $result['skipped'],
                    'failed' => 1,
                    'paused' => true,
                ];
            }

            $remaining = $campaign->targets()
                ->where('is_selected', true)
                ->whereIn('status', ['pending', 'queued'])
                ->count();
            $campaign->update([
                'status' => $remaining === 0 ? 'completed' : 'running',
                'completed_at' => $remaining === 0 ? now() : null,
                'next_run_at' => $remaining === 0 ? null : now()->addSeconds($nextDelay),
            ]);

            return [
                'status' => 'failed',
                'message' => 'Gagal kirim ke @'.$target->username.': '.$errMsg,
                'sent' => 0,
                'skipped' => $result['skipped'],
                'failed' => 1,
                'paused' => false,
            ];
        }

        // Re-check skip history/optout now that numeric ig_user_id is guaranteed
        if ($this->shouldSkipTarget($campaign, $target)) {
            $target->update([
                'status' => 'skipped',
                'error_message' => 'Dilewati (sudah pernah di-DM oleh akun/sesi pengirim ini atau ada di daftar abaikan).',
            ]);
            $result['skipped']++;
            $remaining = $campaign->targets()
                ->where('is_selected', true)
                ->whereIn('status', ['pending', 'queued'])
                ->count();
            $campaign->update([
                'status' => $remaining === 0 ? 'completed' : 'running',
                'completed_at' => $remaining === 0 ? now() : null,
                'next_run_at' => $remaining === 0 ? null : now()->addSeconds(5),
            ]);

            return [
                'status' => 'skipped',
                'message' => 'Target @'.$target->username.' dilewati.',
                'sent' => 0,
                'skipped' => $result['skipped'],
                'failed' => 0,
                'paused' => false,
            ];
        }

        // Optional: Like random recent posts of the target account before sending DM
        if ($campaign->like_before_dm && $target->liked_at === null) {
            $likePauseErr = $this->performPreDmLikes($sender, $campaign, $target, 'saat like');
            if ($likePauseErr !== null) {
                $target->update([
                    'status' => 'failed',
                    'sender_connection_id' => $sender->id,
                    'rendered_message' => $rendered['text'],
                    'variant_index' => $rendered['index'],
                    'error_message' => $likePauseErr,
                ]);

                return [
                    'status' => 'error_paused',
                    'message' => $likePauseErr,
                    'sent' => 0,
                    'skipped' => $result['skipped'],
                    'failed' => 1,
                    'paused' => true,
                ];
            }
        }

        // Optional: Follow target account via Aiograpi before sending DM
        if ($campaign->follow_before_dm && $target->followed_at === null) {
            $followRes = $this->aiograpi->callMethod(
                'user_follow',
                $sender->session_name,
                [],
                ['user_id' => (string) $target->ig_user_id],
                true,
                $sender->proxy
            );

            if ($followRes['ok'] ?? false) {
                $target->update([
                    'follow_status' => 'followed',
                    'followed_at' => now(),
                ]);

                $followDelay = max(0, min(30, (int) ($campaign->follow_delay_seconds ?? 0)));
                if ($followDelay > 0 && ! app()->runningUnitTests()) {
                    sleep($followDelay);
                }
            } else {
                $followErr = (string) ($followRes['message'] ?? 'Gagal follow target sebelum DM.');
                $target->update(['follow_status' => 'failed']);

                if ($this->isFatalCircuitBreakerError($followErr)) {
                    $friendlyPause = $this->quarantineSenderOnFatalError($sender, $followErr, $campaign, 'saat follow');
                    $target->update([
                        'status' => 'failed',
                        'sender_connection_id' => $sender->id,
                        'rendered_message' => $rendered['text'],
                        'variant_index' => $rendered['index'],
                        'error_message' => $friendlyPause,
                    ]);

                    return [
                        'status' => 'error_paused',
                        'message' => $friendlyPause,
                        'sent' => 0,
                        'skipped' => $result['skipped'],
                        'failed' => 1,
                        'paused' => true,
                    ];
                }
            }
        }

        // Send DM via Aiograpi
        $sendRes = $this->aiograpi->callMethod(
            'direct_send',
            $sender->session_name,
            [],
            [
                'text' => $rendered['text'],
                'user_ids' => [(int) $target->ig_user_id],
            ],
            true,
            $sender->proxy
        );

        $minDelay = max(15, (int) $campaign->delay_min_seconds);
        $maxDelay = max($minDelay, (int) $campaign->delay_max_seconds);
        $nextDelay = random_int($minDelay, $maxDelay);

        if ($sendRes['ok'] ?? false) {
            $target->update([
                'status' => 'sent',
                'sender_connection_id' => $sender->id,
                'rendered_message' => $rendered['text'],
                'variant_index' => $rendered['index'],
                'error_message' => null,
                'sent_at' => now(),
            ]);
            $result['sent'] = 1;

            $remaining = $campaign->targets()
                ->where('is_selected', true)
                ->whereIn('status', ['pending', 'queued'])
                ->count();

            if ($remaining === 0) {
                $campaign->update([
                    'status' => 'completed',
                    'last_sent_at' => now(),
                    'completed_at' => now(),
                    'next_run_at' => null,
                    'pause_reason' => null,
                ]);
            } else {
                $campaign->update([
                    'last_sent_at' => now(),
                    'next_run_at' => now()->addSeconds($nextDelay),
                    'pause_reason' => null,
                ]);
            }

            return [
                'status' => 'sent',
                'message' => 'DM terkirim ke @'.$target->username.' via @'.($sender->username ?: $sender->session_name).'.',
                'sent' => 1,
                'skipped' => $result['skipped'],
                'failed' => 0,
                'paused' => false,
            ];
        }

        $errMsg = (string) ($sendRes['message'] ?? 'Gagal mengirim DM via Aiograpi.');
        $target->update([
            'status' => 'failed',
            'sender_connection_id' => $sender->id,
            'rendered_message' => $rendered['text'],
            'variant_index' => $rendered['index'],
            'error_message' => $errMsg,
        ]);
        $result['failed'] = 1;

        if ($this->isFatalCircuitBreakerError($errMsg)) {
            $friendlyPause = $this->quarantineSenderOnFatalError($sender, $errMsg, $campaign);
            $target->update(['error_message' => $friendlyPause]);

            return [
                'status' => 'error_paused',
                'message' => $friendlyPause,
                'sent' => 0,
                'skipped' => $result['skipped'],
                'failed' => 1,
                'paused' => true,
            ];
        }

        // Single-target error -> keep campaign moving after random delay
        $remaining = $campaign->targets()
            ->where('is_selected', true)
            ->whereIn('status', ['pending', 'queued'])
            ->count();

        $campaign->update([
            'status' => $remaining === 0 ? 'completed' : 'running',
            'completed_at' => $remaining === 0 ? now() : null,
            'next_run_at' => $remaining === 0 ? null : now()->addSeconds($nextDelay),
        ]);

        return [
            'status' => 'failed',
            'message' => 'Gagal kirim ke @'.$target->username.': '.$errMsg,
            'sent' => 0,
            'skipped' => $result['skipped'],
            'failed' => 1,
            'paused' => false,
        ];
    }

    /**
     * Send one manual DM immediately to a specific target via the campaign's active Aiograpi sender.
     *
     * @return array{ok: bool, message: string, target: IgDmTarget}
     */
    public function sendTargetManually(
        IgDmCampaign $campaign,
        IgDmTarget $target,
        ?string $customText = null,
        ?bool $followFirst = null
    ): array {
        /** @var InstagramConnection|null $sender */
        $sender = $campaign->senderConnection()->first();
        if (! $sender || $sender->status !== 'active') {
            throw new RuntimeException('Akun Aiograpi pengirim tidak aktif atau terputus.');
        }

        $text = trim((string) ($customText ?? ''));
        $variantIdx = 0;
        if ($text === '') {
            $rendered = $this->renderNextMessage($campaign, $target);
            $text = $rendered['text'];
            $variantIdx = $rendered['index'];
        } else {
            $displayName = trim((string) ($target->full_name ?: $target->username));
            $text = WaTemplate::renderText(str_ireplace(['@{{username}}', '@{{ username }}'], '{{username}}', $text), [
                'nama' => $displayName,
                'name' => $displayName,
                'full_name' => $displayName,
                'username' => '@'.ltrim((string) $target->username, '@'),
                'handle' => ltrim((string) $target->username, '@'),
                'keyword' => (string) ($campaign->keyword ?? ''),
            ]);
        }

        $idRes = $this->resolvePendingTargetNumericId($sender, $target, $campaign, 'saat resolve ID manual');
        if (! $idRes['ok']) {
            $errMsg = (string) ($idRes['error'] ?? 'Gagal mendapatkan ID numerik target Instagram.');
            $target->update([
                'status' => 'failed',
                'sender_connection_id' => $sender->id,
                'error_message' => $errMsg,
            ]);

            throw new RuntimeException($errMsg);
        }

        $shouldFollow = $followFirst ?? (bool) $campaign->follow_before_dm;
        if ($shouldFollow && $target->followed_at === null) {
            $followRes = $this->aiograpi->callMethod(
                'user_follow',
                $sender->session_name,
                [],
                ['user_id' => (string) $target->ig_user_id],
                true,
                $sender->proxy
            );

            if ($followRes['ok'] ?? false) {
                $target->update([
                    'follow_status' => 'followed',
                    'followed_at' => now(),
                ]);

                $followDelay = max(0, min(30, (int) ($campaign->follow_delay_seconds ?? 0)));
                if ($followDelay > 0 && ! app()->runningUnitTests()) {
                    sleep($followDelay);
                }
            } else {
                $followErr = (string) ($followRes['message'] ?? 'Gagal follow target sebelum DM.');
                $target->update(['follow_status' => 'failed']);

                if ($this->isFatalCircuitBreakerError($followErr)) {
                    $friendlyPause = $this->quarantineSenderOnFatalError($sender, $followErr, $campaign, 'saat follow manual');

                    throw new RuntimeException($friendlyPause);
                }
            }
        }

        $sendRes = $this->aiograpi->callMethod(
            'direct_send',
            $sender->session_name,
            [],
            [
                'text' => $text,
                'user_ids' => [(int) $target->ig_user_id],
            ],
            true,
            $sender->proxy
        );

        if ($sendRes['ok'] ?? false) {
            $target->update([
                'is_selected' => true,
                'status' => 'sent',
                'sender_connection_id' => $sender->id,
                'rendered_message' => $text,
                'variant_index' => $variantIdx,
                'error_message' => null,
                'sent_at' => now(),
            ]);

            $remaining = $campaign->targets()
                ->where('is_selected', true)
                ->whereIn('status', ['pending', 'queued'])
                ->count();

            if ($remaining === 0) {
                $campaign->update([
                    'status' => 'completed',
                    'last_sent_at' => now(),
                    'completed_at' => now(),
                    'next_run_at' => null,
                    'pause_reason' => null,
                ]);
            } else {
                $campaign->update(['last_sent_at' => now()]);
            }

            return [
                'ok' => true,
                'message' => 'DM manual berhasil dikirim ke @'.$target->username.' via @'.($sender->username ?: $sender->session_name).'.',
                'target' => $target->fresh(),
            ];
        }

        $errMsg = (string) ($sendRes['message'] ?? 'Gagal mengirim DM manual via Aiograpi.');
        $target->update([
            'status' => 'failed',
            'sender_connection_id' => $sender->id,
            'rendered_message' => $text,
            'variant_index' => $variantIdx,
            'error_message' => $errMsg,
        ]);

        if ($this->isFatalCircuitBreakerError($errMsg)) {
            $friendlyPause = $this->quarantineSenderOnFatalError($sender, $errMsg, $campaign);
            $target->update(['error_message' => $friendlyPause]);

            throw new RuntimeException($friendlyPause);
        }

        throw new RuntimeException($errMsg);
    }

    /**
     * Mark a specific campaign target as already sent manually outside automated queue.
     *
     * @return array{ok: bool, message: string, target: IgDmTarget}
     */
    public function markTargetSentManually(
        IgDmCampaign $campaign,
        IgDmTarget $target,
        ?string $messageNote = null,
        bool $markFollowed = false
    ): array {
        $note = trim((string) ($messageNote ?? ''));
        $savedMessage = $note !== ''
            ? $note
            : (trim((string) ($target->rendered_message ?? '')) !== '' ? $target->rendered_message : '[Tandai terkirim manual]');

        $updates = [
            'is_selected' => true,
            'status' => 'sent',
            'sender_connection_id' => $target->sender_connection_id ?: $campaign->sender_connection_id,
            'rendered_message' => $savedMessage,
            'error_message' => null,
            'sent_at' => $target->sent_at ?? now(),
        ];

        if ($markFollowed && $target->followed_at === null) {
            $updates['follow_status'] = 'followed';
            $updates['followed_at'] = now();
        }

        $target->update($updates);

        $remaining = $campaign->targets()
            ->where('is_selected', true)
            ->whereIn('status', ['pending', 'queued'])
            ->count();

        if ($remaining === 0) {
            $campaign->update([
                'status' => 'completed',
                'completed_at' => $campaign->completed_at ?? now(),
                'next_run_at' => null,
                'pause_reason' => null,
            ]);
        }

        return [
            'ok' => true,
            'message' => 'Target @'.$target->username.' ditandai sudah terkirim manual.',
            'target' => $target->fresh(),
        ];
    }

    /**
     * Build statistics and recent DM result rows for the active workspace.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getWorkspaceStats(?User $user, ?string $workspaceId = null, array $filters = []): array
    {
        if (! IgDmCampaign::tableReady() || ! IgDmTarget::tableReady()) {
            return [
                'summary' => [
                    'total_campaigns' => 0,
                    'running_campaigns' => 0,
                    'total_sent' => 0,
                    'sent_today' => 0,
                    'sent_last_hour' => 0,
                    'queued' => 0,
                    'skipped' => 0,
                    'failed' => 0,
                    'success_rate' => 0,
                    'optouts' => 0,
                ],
                'campaigns' => [],
                'results' => [],
            ];
        }

        $nowUtc = now();
        $todayStartUtc = Carbon::now('Asia/Jakarta')->startOfDay()->utc();

        $baseTargets = IgDmTarget::query()->accessibleBy($user, $workspaceId);
        $totalSent = (clone $baseTargets)->where('status', 'sent')->count();
        $sentToday = (clone $baseTargets)->where('status', 'sent')->where('sent_at', '>=', $todayStartUtc)->count();
        $sentLastHour = (clone $baseTargets)->where('status', 'sent')->where('sent_at', '>=', $nowUtc->copy()->subHour())->count();
        $queuedCount = (clone $baseTargets)->where('is_selected', true)->whereIn('status', ['pending', 'queued'])->count();
        $skippedCount = (clone $baseTargets)->where('status', 'skipped')->count();
        $failedCount = (clone $baseTargets)->where('status', 'failed')->count();
        $denom = $totalSent + $failedCount;
        $successRate = $denom > 0 ? round(($totalSent / $denom) * 100, 1) : 0.0;

        $campaigns = IgDmCampaign::query()
            ->accessibleBy($user, $workspaceId)
            ->with(['senderConnection', 'template', 'targetGroup'])
            ->withCount([
                'targets as selected_count' => fn ($q) => $q->where('is_selected', true),
                'targets as sent_count' => fn ($q) => $q->where('status', 'sent'),
                'targets as queued_count' => fn ($q) => $q->where('is_selected', true)->whereIn('status', ['pending', 'queued']),
                'targets as skipped_count' => fn ($q) => $q->where('status', 'skipped'),
                'targets as failed_count' => fn ($q) => $q->where('status', 'failed'),
            ])
            ->orderByDesc('id')
            ->get()
            ->map(function (IgDmCampaign $c): array {
                $sel = (int) ($c->selected_count ?? 0);
                $sent = (int) ($c->sent_count ?? 0);
                $done = $sent + (int) ($c->skipped_count ?? 0) + (int) ($c->failed_count ?? 0);
                $pct = $sel > 0 ? min(100, (int) round(($done / $sel) * 100)) : 0;

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'keyword' => $c->keyword,
                    'search_source' => $c->search_source,
                    'target_group_id' => $c->target_group_id,
                    'target_group_name' => $c->targetGroup?->name,
                    'status' => $c->status,
                    'pause_reason' => $c->pause_reason,
                    'hourly_limit' => $c->hourly_limit,
                    'daily_limit' => $c->daily_limit,
                    'delay_min_seconds' => $c->delay_min_seconds,
                    'delay_max_seconds' => $c->delay_max_seconds,
                    'active_hours_start' => $c->active_hours_start,
                    'active_hours_end' => $c->active_hours_end,
                    'follow_before_dm' => (bool) ($c->follow_before_dm ?? false),
                    'follow_delay_seconds' => (int) ($c->follow_delay_seconds ?? 5),
                    'sender_connection_id' => $c->sender_connection_id,
                    'sender_label' => $c->senderConnection
                        ? '@'.($c->senderConnection->username ?: $c->senderConnection->session_name)
                        : '-',
                    'template_name' => $c->template?->name ?: 'Custom Variant ('.count((array) ($c->message_variants ?? [])).')',
                    'selected_count' => $sel,
                    'sent_count' => $sent,
                    'queued_count' => (int) ($c->queued_count ?? 0),
                    'skipped_count' => (int) ($c->skipped_count ?? 0),
                    'failed_count' => (int) ($c->failed_count ?? 0),
                    'progress_pct' => $pct,
                    'detail_url' => route('dm.campaigns.show', $c),
                    'next_run_wib' => $c->next_run_at ? $c->next_run_at->setTimezone('Asia/Jakarta')->format('d M H:i:s').' WIB' : null,
                    'last_sent_wib' => $c->last_sent_at ? $c->last_sent_at->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB' : null,
                    'created_wib' => optional($c->created_at)?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                ];
            })
            ->values()
            ->all();

        $resultsQuery = IgDmTarget::query()
            ->accessibleBy($user, $workspaceId)
            ->with(['campaign:id,name,keyword', 'senderConnection:id,username,session_name'])
            ->where('is_selected', true);

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $resultsQuery->where('status', (string) $filters['status']);
        }
        if (! empty($filters['campaign_id'])) {
            $resultsQuery->where('campaign_id', (int) $filters['campaign_id']);
        }
        if (! empty($filters['sender_id'])) {
            $resultsQuery->where('sender_connection_id', (int) $filters['sender_id']);
        }
        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $resultsQuery->where(function ($sub) use ($q): void {
                $sub->where('username', 'like', "%{$q}%")
                    ->orWhere('full_name', 'like', "%{$q}%")
                    ->orWhere('rendered_message', 'like', "%{$q}%");
            });
        }

        $results = $resultsQuery
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit(150)
            ->get()
            ->map(fn (IgDmTarget $t) => [
                'id' => $t->id,
                'campaign_id' => $t->campaign_id,
                'campaign_name' => $t->campaign?->name ?? '-',
                'keyword' => $t->campaign?->keyword ?? '',
                'ig_user_id' => $t->ig_user_id,
                'username' => $t->username,
                'full_name' => $t->full_name,
                'avatar_url' => $t->avatar_url,
                'sender_label' => $t->senderConnection
                    ? '@'.($t->senderConnection->username ?: $t->senderConnection->session_name)
                    : '-',
                'status' => $t->status,
                'follow_status' => $t->follow_status,
                'followed_at_wib' => $t->followed_at ? $t->followed_at->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : null,
                'rendered_message' => $t->rendered_message,
                'error_message' => $t->error_message,
                'sent_at_wib' => $t->sent_at ? $t->sent_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
            ])
            ->values()
            ->all();

        $optoutsCount = IgDmOptout::tableReady()
            ? IgDmOptout::query()
                ->when($workspaceId !== null && $workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->count()
            : 0;

        return [
            'summary' => [
                'total_campaigns' => count($campaigns),
                'running_campaigns' => count(array_filter($campaigns, fn ($c) => $c['status'] === 'running')),
                'total_sent' => $totalSent,
                'sent_today' => $sentToday,
                'sent_last_hour' => $sentLastHour,
                'queued' => $queuedCount,
                'skipped' => $skippedCount,
                'failed' => $failedCount,
                'success_rate' => $successRate,
                'optouts' => $optoutsCount,
            ],
            'campaigns' => $campaigns,
            'results' => $results,
        ];
    }

    private function shouldSkipTarget(IgDmCampaign $campaign, IgDmTarget $target): bool
    {
        $cleanUser = strtolower(ltrim(trim((string) $target->username), '@'));

        if (IgDmOptout::tableReady()) {
            $optedOut = IgDmOptout::query()
                ->when($campaign->workspace_id !== null && $campaign->workspace_id !== '', fn ($q) => $q->where('workspace_id', $campaign->workspace_id))
                ->where(function ($q) use ($target, $cleanUser): void {
                    $q->where('ig_user_id', $target->ig_user_id);
                    if ($cleanUser !== '') {
                        $q->orWhereRaw('LOWER(username) = ?', [$cleanUser]);
                    }
                })
                ->exists();
            if ($optedOut) {
                return true;
            }
        }

        if ($campaign->skip_already_dmed) {
            $senderId = (int) ($campaign->sender_connection_id ?? 0);
            if ($senderId <= 0) {
                return false;
            }

            $sentInCampaigns = IgDmTarget::query()
                ->where('sender_connection_id', $senderId)
                ->when($campaign->workspace_id !== null && $campaign->workspace_id !== '', fn ($q) => $q->where('workspace_id', $campaign->workspace_id))
                ->where('status', 'sent')
                ->where('id', '!=', $target->id)
                ->where(function ($q) use ($target, $cleanUser): void {
                    if ($target->ig_user_id !== null && $target->ig_user_id !== '') {
                        $q->where('ig_user_id', $target->ig_user_id);
                    }
                    if ($cleanUser !== '') {
                        $q->orWhereRaw('LOWER(username) = ?', [$cleanUser]);
                    }
                })
                ->exists();

            if ($sentInCampaigns) {
                return true;
            }

            if (IgAutomationLog::tableReady()) {
                return IgAutomationLog::query()
                    ->where('instagram_connection_id', $senderId)
                    ->where('event_type', 'follower.new')
                    ->where('status', 'sent')
                    ->where(function ($q) use ($target, $cleanUser): void {
                        if ($target->ig_user_id !== null && $target->ig_user_id !== '') {
                            $q->where('actor_ig_user_id', $target->ig_user_id);
                        }
                        if ($cleanUser !== '') {
                            $q->orWhereRaw('LOWER(actor_username) = ?', [$cleanUser]);
                        }
                    })
                    ->exists();
            }
        }

        return false;
    }

    /**
     * Resolve numeric Instagram user_id for extension-collected targets stored with `pending:<username>`.
     *
     * @return array{ok: bool, paused: bool, error: string|null}
     */
    private function resolvePendingTargetNumericId(
        InstagramConnection $sender,
        IgDmTarget $target,
        ?IgDmCampaign $campaign = null,
        string $phaseLabel = ''
    ): array {
        $currentId = trim((string) $target->ig_user_id);
        if ($currentId !== '' && ctype_digit($currentId)) {
            return ['ok' => true, 'paused' => false, 'error' => null];
        }

        $username = ltrim(trim((string) $target->username), '@');
        if ($username === '') {
            return ['ok' => false, 'paused' => false, 'error' => 'Username target kosong sehingga tidak bisa resolve ID Instagram.'];
        }

        $res = $this->aiograpi->callMethod(
            'user_info_by_username',
            $sender->session_name,
            [],
            ['username' => $username, 'use_cache' => true],
            true,
            $sender->proxy
        );

        if (! ($res['ok'] ?? false)) {
            $errMsg = (string) ($res['message'] ?? 'Gagal mengambil profil @'.$username.' dari Aiograpi.');
            if ($this->isFatalCircuitBreakerError($errMsg)) {
                $friendly = $this->quarantineSenderOnFatalError($sender, $errMsg, $campaign, $phaseLabel);

                return ['ok' => false, 'paused' => true, 'error' => $friendly];
            }

            return ['ok' => false, 'paused' => false, 'error' => $errMsg];
        }

        $userObj = is_array($res['result'] ?? null) ? $res['result'] : [];
        $resolvedPk = trim((string) ($userObj['pk'] ?? $userObj['id'] ?? ''));
        if ($resolvedPk === '' || ! ctype_digit($resolvedPk)) {
            return ['ok' => false, 'paused' => false, 'error' => 'ID Instagram @'.$username.' tidak ditemukan pada respons Aiograpi.'];
        }

        $updates = ['ig_user_id' => $resolvedPk];
        $fullName = trim((string) ($userObj['full_name'] ?? ''));
        $avatar = trim((string) ($userObj['profile_pic_url'] ?? $userObj['profile_pic_url_hd'] ?? ''));
        if (($target->full_name === null || trim((string) $target->full_name) === '') && $fullName !== '') {
            $updates['full_name'] = $fullName;
        }
        if (($target->avatar_url === null || trim((string) $target->avatar_url) === '') && $avatar !== '') {
            $updates['avatar_url'] = $avatar;
        }
        $target->update($updates);

        if ($campaign && $campaign->target_group_id && IgDmTargetGroupItem::tableReady()) {
            $alreadyGroupItem = IgDmTargetGroupItem::query()
                ->where('group_id', $campaign->target_group_id)
                ->where('ig_user_id', $resolvedPk)
                ->exists();
            if (! $alreadyGroupItem) {
                IgDmTargetGroupItem::query()
                    ->where('group_id', $campaign->target_group_id)
                    ->whereRaw('LOWER(username) = ?', [strtolower($username)])
                    ->update(['ig_user_id' => $resolvedPk]);
            }
        }

        return ['ok' => true, 'paused' => false, 'error' => null];
    }

    /**
     * Parse raw usernames or instagram.com profile URLs (multiline/comma/whitespace) into normalized target entries.
     *
     * @return array<int, array{username: string, ig_user_id: string, full_name: string|null, avatar_url: string|null, biography: string|null, is_private: bool, is_verified: bool, source_label: string}>
     */
    public function parseBulkInstagramInput(string $rawText, string $sourceLabel = 'chrome_ext_bulk'): array
    {
        $reserved = [
            'explore', 'reels', 'reel', 'p', 'tv', 'stories', 'direct', 'accounts',
            'about', 'legal', 'privacy', 'terms', 'developer', 'api', 'directory',
            'nametag', 'challenge', 'session', 'emails', 'qr', 'your_activity',
        ];

        $tokens = preg_split('/[\r\n,;\s]+/', trim($rawText)) ?: [];
        $parsed = [];
        $seen = [];

        foreach ($tokens as $tok) {
            $tok = trim($tok);
            if ($tok === '') {
                continue;
            }

            $username = '';
            if (preg_match('#(?:https?://)?(?:www\.)?instagram\.com/([^/?\#]+)#i', $tok, $m)) {
                $username = ltrim(trim($m[1]), '@');
            } else {
                $username = ltrim($tok, '@/');
                $username = explode('?', $username)[0];
                $username = explode('/', $username)[0];
            }

            $lower = strtolower($username);
            if (
                $lower === ''
                || in_array($lower, $reserved, true)
                || preg_match('/^[a-z0-9._]{1,30}$/', $lower) !== 1
                || isset($seen[$lower])
            ) {
                continue;
            }

            $seen[$lower] = true;
            $parsed[] = [
                'username' => $lower,
                'ig_user_id' => 'pending:'.$lower,
                'full_name' => null,
                'avatar_url' => null,
                'biography' => null,
                'is_private' => false,
                'is_verified' => false,
                'source_label' => $sourceLabel,
            ];
        }

        return $parsed;
    }

    /**
     * Upsert Chrome-extension or bulk-pasted accounts into a target group without duplicating usernames or IDs.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{added: int, updated: int, skipped: int, total_in_group: int}
     */
    public function upsertTargetsIntoGroup(
        IgDmTargetGroup $group,
        array $items,
        ?string $workspaceId = null,
        string $defaultSourceLabel = 'chrome_ext'
    ): array {
        $reserved = [
            'explore', 'reels', 'reel', 'p', 'tv', 'stories', 'direct', 'accounts',
            'about', 'legal', 'privacy', 'terms', 'developer', 'api', 'directory', 'nametag',
        ];

        $added = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($items as $raw) {
            if (! is_array($raw)) {
                $skipped++;
                continue;
            }

            $username = ltrim(trim((string) ($raw['username'] ?? '')), '@/');
            $username = explode('?', $username)[0];
            $username = explode('/', $username)[0];
            $lower = strtolower($username);

            if ($lower === '' || in_array($lower, $reserved, true) || preg_match('/^[a-z0-9._]{1,30}$/', $lower) !== 1) {
                $skipped++;
                continue;
            }

            if (array_key_exists('is_selected', $raw) && ! $raw['is_selected']) {
                $skipped++;
                continue;
            }

            $rawId = trim((string) ($raw['ig_user_id'] ?? ''));
            $effectiveId = ($rawId !== '' && ctype_digit($rawId)) ? $rawId : ('pending:'.$lower);

            $existing = IgDmTargetGroupItem::query()
                ->where('group_id', $group->id)
                ->where(function ($q) use ($effectiveId, $lower): void {
                    $q->where('ig_user_id', $effectiveId)
                        ->orWhereRaw('LOWER(username) = ?', [$lower]);
                })
                ->first();

            $fullName = isset($raw['full_name']) && trim((string) $raw['full_name']) !== '' ? trim((string) $raw['full_name']) : null;
            $avatarUrl = isset($raw['avatar_url']) && trim((string) $raw['avatar_url']) !== '' ? trim((string) $raw['avatar_url']) : null;
            $bio = isset($raw['biography']) && trim((string) $raw['biography']) !== '' ? trim((string) $raw['biography']) : null;

            if ($existing) {
                $patch = ['is_selected' => true];
                if (ctype_digit($effectiveId) && ! ctype_digit((string) $existing->ig_user_id)) {
                    $patch['ig_user_id'] = $effectiveId;
                }
                if ($fullName !== null && ($existing->full_name === null || trim((string) $existing->full_name) === '')) {
                    $patch['full_name'] = $fullName;
                }
                if ($avatarUrl !== null && ($existing->avatar_url === null || trim((string) $existing->avatar_url) === '')) {
                    $patch['avatar_url'] = $avatarUrl;
                }
                if ($bio !== null && ($existing->biography === null || trim((string) $existing->biography) === '')) {
                    $patch['biography'] = $bio;
                }
                $existing->update($patch);
                $updated++;
                continue;
            }

            IgDmTargetGroupItem::query()->create([
                'group_id' => $group->id,
                'workspace_id' => $workspaceId ?: $group->workspace_id,
                'ig_user_id' => $effectiveId,
                'username' => $lower,
                'full_name' => $fullName,
                'avatar_url' => $avatarUrl,
                'biography' => $bio,
                'follower_count' => isset($raw['follower_count']) && is_numeric($raw['follower_count']) ? (int) $raw['follower_count'] : null,
                'is_private' => (bool) ($raw['is_private'] ?? false),
                'is_verified' => (bool) ($raw['is_verified'] ?? false),
                'source_label' => isset($raw['source_label']) && trim((string) $raw['source_label']) !== ''
                    ? trim((string) $raw['source_label'])
                    : $defaultSourceLabel,
                'is_selected' => true,
            ]);
            $added++;
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'skipped' => $skipped,
            'total_in_group' => $group->items()->count(),
        ];
    }

    /**
     * List saved target groups in the workspace with item & selected counts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTargetGroups(?User $user, ?string $workspaceId = null): array
    {
        if (! IgDmTargetGroup::tableReady()) {
            return [];
        }

        return IgDmTargetGroup::query()
            ->accessibleBy($user, $workspaceId)
            ->with('searchConnection:id,username,session_name')
            ->withCount([
                'items as total_count',
                'items as selected_count' => fn ($q) => $q->where('is_selected', true),
                'campaigns as campaigns_count',
            ])
            ->orderByDesc('id')
            ->get()
            ->map(fn (IgDmTargetGroup $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'keyword' => $g->keyword,
                'search_source' => $g->search_source,
                'search_account' => $g->searchConnection ? '@'.($g->searchConnection->username ?: $g->searchConnection->session_name) : '-',
                'total_count' => (int) ($g->total_count ?? 0),
                'selected_count' => (int) ($g->selected_count ?? 0),
                'campaigns_count' => (int) ($g->campaigns_count ?? 0),
                'detail_url' => route('dm.targets.show', $g),
                'created_wib' => optional($g->created_at)?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
            ])
            ->values()
            ->all();
    }

    /**
     * Build detailed progress metrics & target log list for a single campaign.
     *
     * @return array<string, mixed>
     */
    public function getCampaignDetail(IgDmCampaign $campaign, string $statusFilter = 'all', string $search = ''): array
    {
        $campaign->load(['senderConnection', 'template', 'targetGroup']);

        $selectedCount = $campaign->targets()->where('is_selected', true)->count();
        $sentCount = $campaign->targets()->where('status', 'sent')->count();
        $queuedCount = $campaign->targets()->where('is_selected', true)->whereIn('status', ['pending', 'queued'])->count();
        $skippedCount = $campaign->targets()->where('status', 'skipped')->count();
        $failedCount = $campaign->targets()->where('status', 'failed')->count();
        $processed = $sentCount + $skippedCount + $failedCount;
        $progressPct = $selectedCount > 0 ? min(100, (int) round(($processed / $selectedCount) * 100)) : 0;

        $sender = $campaign->senderConnection;
        $rateState = ($sender && $sender->status === 'active')
            ? $this->calculateSenderRateState($sender, $campaign)
            : ['sent_last_hour' => 0, 'sent_today' => 0, 'allowed' => false, 'reason' => 'Akun Aiograpi tidak aktif.'];

        $targetsQuery = $campaign->targets()
            ->with('senderConnection:id,username,session_name')
            ->where('is_selected', true);

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $targetsQuery->where('status', $statusFilter);
        }
        if (trim($search) !== '') {
            $q = trim($search);
            $targetsQuery->where(function ($sub) use ($q): void {
                $sub->where('username', 'like', "%{$q}%")
                    ->orWhere('full_name', 'like', "%{$q}%")
                    ->orWhere('rendered_message', 'like', "%{$q}%");
            });
        }

        $rawVariants = [];
        if ($campaign->template && is_array($campaign->template->variants)) {
            $rawVariants = array_values(array_filter($campaign->template->variants, fn ($v) => is_string($v) && trim($v) !== ''));
        }
        if ($rawVariants === [] && is_array($campaign->message_variants)) {
            $rawVariants = array_values(array_filter($campaign->message_variants, fn ($v) => is_string($v) && trim($v) !== ''));
        }

        $targets = $targetsQuery
            ->orderByRaw("CASE status WHEN 'sent' THEN 1 WHEN 'failed' THEN 2 WHEN 'queued' THEN 3 WHEN 'pending' THEN 4 ELSE 5 END")
            ->orderByDesc('sent_at')
            ->orderBy('id')
            ->get()
            ->map(function (IgDmTarget $t) use ($rawVariants, $campaign): array {
                $previewMsg = $t->rendered_message;
                if (($previewMsg === null || trim((string) $previewMsg) === '') && $rawVariants !== []) {
                    $tplText = $rawVariants[$t->id % count($rawVariants)];
                    $displayName = trim((string) ($t->full_name ?: $t->username));
                    $previewMsg = WaTemplate::renderText(str_ireplace(['@{{username}}', '@{{ username }}'], '{{username}}', $tplText), [
                        'nama' => $displayName,
                        'name' => $displayName,
                        'full_name' => $displayName,
                        'username' => '@'.ltrim((string) $t->username, '@'),
                        'handle' => ltrim((string) $t->username, '@'),
                        'keyword' => (string) ($campaign->keyword ?? ''),
                    ]);
                }

                return [
                    'id' => $t->id,
                    'ig_user_id' => $t->ig_user_id,
                    'username' => $t->username,
                    'full_name' => $t->full_name,
                    'avatar_url' => $t->avatar_url,
                    'status' => $t->status,
                    'follow_status' => $t->follow_status,
                    'followed_at_wib' => $t->followed_at ? $t->followed_at->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : null,
                    'like_status' => $t->like_status,
                    'liked_count' => (int) ($t->liked_count ?? 0),
                    'liked_at_wib' => $t->liked_at ? $t->liked_at->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : null,
                    'rendered_message' => $t->rendered_message,
                    'suggested_message' => $previewMsg,
                    'error_message' => $t->error_message,
                    'sender_label' => $t->senderConnection
                        ? '@'.($t->senderConnection->username ?: $t->senderConnection->session_name)
                        : '-',
                    'sent_at_wib' => $t->sent_at ? $t->sent_at->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : null,
                ];
            })
            ->values()
            ->all();

        return [
            'campaign' => [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'keyword' => $campaign->keyword,
                'target_group_id' => $campaign->target_group_id,
                'target_group_name' => $campaign->targetGroup?->name,
                'target_group_url' => $campaign->targetGroup ? route('dm.targets.show', $campaign->targetGroup) : null,
                'status' => $campaign->status,
                'pause_reason' => $campaign->pause_reason,
                'hourly_limit' => $campaign->hourly_limit,
                'daily_limit' => $campaign->daily_limit,
                'delay_min_seconds' => $campaign->delay_min_seconds,
                'delay_max_seconds' => $campaign->delay_max_seconds,
                'active_hours_start' => $campaign->active_hours_start,
                'active_hours_end' => $campaign->active_hours_end,
                'skip_already_dmed' => $campaign->skip_already_dmed,
                'follow_before_dm' => (bool) ($campaign->follow_before_dm ?? false),
                'follow_delay_seconds' => (int) ($campaign->follow_delay_seconds ?? 5),
                'like_before_dm' => (bool) ($campaign->like_before_dm ?? false),
                'like_posts_min' => (int) ($campaign->like_posts_min ?? 1),
                'like_posts_max' => (int) ($campaign->like_posts_max ?? 3),
                'like_recent_pool' => (int) ($campaign->like_recent_pool ?? 6),
                'sender_label' => $sender ? '@'.($sender->username ?: $sender->session_name) : '-',
                'sender_display_name' => $sender?->display_name ?? '-',
                'template_name' => $campaign->template?->name ?: 'Custom Variant ('.count((array) ($campaign->message_variants ?? [])).')',
                'selected_count' => $selectedCount,
                'sent_count' => $sentCount,
                'queued_count' => $queuedCount,
                'skipped_count' => $skippedCount,
                'failed_count' => $failedCount,
                'processed_count' => $processed,
                'progress_pct' => $progressPct,
                'sent_last_hour' => (int) ($rateState['sent_last_hour'] ?? 0),
                'sent_today' => (int) ($rateState['sent_today'] ?? 0),
                'next_run_wib' => $campaign->next_run_at ? $campaign->next_run_at->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : null,
                'last_sent_wib' => $campaign->last_sent_at ? $campaign->last_sent_at->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : null,
                'started_wib' => $campaign->started_at ? $campaign->started_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
                'completed_wib' => $campaign->completed_at ? $campaign->completed_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : null,
            ],
            'targets' => $targets,
        ];
    }

    /**
     * Randomly like 1..N of a target's recent posts before sending DM.
     * Returns fatal quarantine pause string if a security block occurs, or null otherwise.
     */
    private function performPreDmLikes(
        InstagramConnection $sender,
        IgDmCampaign $campaign,
        IgDmTarget $target,
        string $phaseLabel = 'saat like'
    ): ?string {
        if ($target->is_private) {
            $target->update([
                'like_status' => 'skipped',
                'liked_count' => 0,
                'liked_at' => now(),
            ]);

            return null;
        }

        $poolAmount = max(2, min(15, (int) ($campaign->like_recent_pool ?? 6)));
        $mediasRes = $this->aiograpi->callMethod(
            'user_medias',
            $sender->session_name,
            [],
            ['user_id' => (string) $target->ig_user_id, 'amount' => $poolAmount],
            true,
            $sender->proxy
        );

        if (! ($mediasRes['ok'] ?? false)) {
            $errMsg = (string) ($mediasRes['message'] ?? 'Gagal mengambil postingan terbaru target.');
            $target->update(['like_status' => 'failed']);

            if ($this->isFatalCircuitBreakerError($errMsg)) {
                return $this->quarantineSenderOnFatalError($sender, $errMsg, $campaign, $phaseLabel);
            }

            return null;
        }

        $rawMedias = is_array($mediasRes['result'] ?? null) ? $mediasRes['result'] : [];
        $eligibleIds = [];
        foreach ($rawMedias as $m) {
            if (! is_array($m)) {
                continue;
            }
            if (! empty($m['has_liked'])) {
                continue;
            }
            $mid = trim((string) ($m['id'] ?? $m['pk'] ?? ''));
            if ($mid !== '' && ! in_array($mid, $eligibleIds, true)) {
                $eligibleIds[] = $mid;
            }
        }

        if ($eligibleIds === []) {
            $target->update([
                'like_status' => 'skipped',
                'liked_count' => 0,
                'liked_at' => now(),
            ]);

            return null;
        }

        // Randomize both WHICH recent posts are picked and HOW MANY within [min..max]
        shuffle($eligibleIds);
        $minLikes = max(1, min(10, (int) ($campaign->like_posts_min ?? 1)));
        $maxLikes = max($minLikes, min(10, (int) ($campaign->like_posts_max ?? 3)));
        $wantCount = min(count($eligibleIds), random_int($minLikes, $maxLikes));
        $chosenIds = array_slice($eligibleIds, 0, $wantCount);

        $likedCount = 0;
        foreach ($chosenIds as $idx => $mediaId) {
            $likeRes = $this->aiograpi->callMethod(
                'media_like',
                $sender->session_name,
                [],
                ['media_id' => $mediaId],
                true,
                $sender->proxy
            );

            if ($likeRes['ok'] ?? false) {
                $likedCount++;
                if (! app()->runningUnitTests()) {
                    sleep(random_int(2, 5));
                }
            } else {
                $likeErr = (string) ($likeRes['message'] ?? 'Gagal me-like postingan.');
                if ($this->isFatalCircuitBreakerError($likeErr)) {
                    $target->update([
                        'like_status' => 'failed',
                        'liked_count' => $likedCount,
                    ]);

                    return $this->quarantineSenderOnFatalError($sender, $likeErr, $campaign, $phaseLabel);
                }
            }
        }

        $target->update([
            'like_status' => $likedCount > 0 ? 'liked' : 'failed',
            'liked_count' => $likedCount,
            'liked_at' => now(),
        ]);

        if ($likedCount > 0 && ! app()->runningUnitTests()) {
            sleep(random_int(2, 6));
        }

        return null;
    }

    private function isFatalCircuitBreakerError(string $message): bool
    {
        foreach (self::FATAL_ERROR_MARKERS as $marker) {
            if (stripos($message, $marker) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Halt the sender connection immediately and pause ALL active campaigns using it
     * so repeated login/DM attempts never escalate into a permanent ban.
     */
    private function quarantineSenderOnFatalError(
        InstagramConnection $sender,
        string $errMsg,
        ?IgDmCampaign $currentCampaign = null,
        string $phaseLabel = ''
    ): string {
        $classified = AiograpiService::classifyRestriction($errMsg);
        $phasePrefix = $phaseLabel !== '' ? " ({$phaseLabel})" : '';
        $reasonPrefix = $classified ? $classified['short'] : 'Pembatasan Keamanan Instagram';
        $friendly = "Auto-pause demi keamanan akun{$phasePrefix} [{$reasonPrefix}]: {$errMsg}";
        if ($classified && ! empty($classified['guide'])) {
            $friendly .= ' — '.$classified['guide'];
        }

        $isHardLock = ($classified['type'] ?? null) === 'suspended'
            || ($classified['type'] ?? null) === 'challenge'
            || stripos($errMsg, 'LoginRequired') !== false
            || stripos($errMsg, 'login_required') !== false
            || stripos($errMsg, 'ChallengeRequired') !== false
            || stripos($errMsg, 'challenge_required') !== false
            || stripos($errMsg, 'checkpoint') !== false
            || stripos($errMsg, 'AccountSuspended') !== false;

        $connUpdate = [
            'last_error' => $friendly,
        ];
        if ($isHardLock) {
            $connUpdate['status'] = 'expired';
        }
        if (Schema::hasColumn('instagram_connections', 'suspended_reason')) {
            $connUpdate['suspended_reason'] = $errMsg;
        }
        if (Schema::hasColumn('instagram_connections', 'cooldown_until')) {
            $connUpdate['cooldown_until'] = now()->addHours($isHardLock ? 24 : 6);
        }
        $sender->update($connUpdate);

        // Pause ALL running campaigns using this sender so sibling campaigns do not retry and trigger a ban
        IgDmCampaign::query()
            ->where('sender_connection_id', $sender->id)
            ->where('status', 'running')
            ->update([
                'status' => 'error_paused',
                'pause_reason' => $friendly,
                'next_run_at' => null,
            ]);

        if ($currentCampaign) {
            $currentCampaign->update([
                'status' => 'error_paused',
                'pause_reason' => $friendly,
                'next_run_at' => null,
            ]);
        }

        return $friendly;
    }
}
