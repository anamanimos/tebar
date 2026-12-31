<?php

namespace App\Http\Controllers;

use App\Models\InstagramConnection;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiograpiService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class InstagramController extends Controller
{
    public function __construct(
        private readonly AiograpiService $aiograpi,
    ) {}

    /**
     * List existing sessions on the configured Aiograpi server (Admin only).
     */
    public function sessions(Request $request): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            return response()->json([
                'ok' => false,
                'configured' => false,
                'sessions' => [],
                'message' => 'Hanya Administrator yang dapat mengakses daftar sesi server Aiograpi.',
            ], 403);
        }

        $cfg = $this->aiograpi->resolveConfig();
        if (! $cfg['is_configured']) {
            return response()->json([
                'ok' => false,
                'configured' => false,
                'sessions' => [],
                'message' => 'Server Instagram (Aiograpi) belum dikonfigurasi oleh Administrator.',
            ], 422);
        }

        $activeWs = trim((string) ($request->query('workspace_id') ?: app(WorkspaceContextResolver::class)->activeWorkspaceId($request, $request->user())));
        $res = $this->aiograpi->listServerSessions($activeWs);

        return response()->json([
            'ok' => $res['ok'],
            'configured' => true,
            'sessions' => $res['sessions'] ?? [],
            'message' => $res['message'] ?? null,
        ], ($res['ok'] ?? false) ? 200 : 422);
    }

    /**
     * Export any saved session JSON directly from Aiograpi server (Admin only).
     */
    public function exportServerSession(Request $request, string $sessionName): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            return response()->json([
                'ok' => false,
                'message' => 'Hanya Administrator yang dapat mengekspor sesi server Aiograpi.',
            ], 403);
        }

        $cleanName = $this->aiograpi->sanitizeSessionName($sessionName);
        $settings = $this->aiograpi->exportSession($cleanName);
        if (! is_array($settings)) {
            return response()->json([
                'ok' => false,
                'message' => 'Data session tidak ditemukan atau gagal diekspor dari server Aiograpi.',
            ], 404);
        }

        return response()->json([
            'ok' => true,
            'session_name' => $cleanName,
            'settings' => $settings,
        ]);
    }

    /**
     * Issue a single-use WebSocket ticket for interactive browser login without exposing Aiograpi API Key.
     */
    public function browserLoginTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workspace_id' => ['nullable', 'string', 'max:120'],
            'session_name' => ['nullable', 'string', 'max:120'],
            'tebar_account_id' => ['nullable', 'string', 'max:120'],
            'tebar_username' => ['nullable', 'string', 'max:120'],
            'proxy' => ['nullable', 'string', 'max:255'],
            'width' => ['nullable', 'integer', 'min:360', 'max:1280'],
            'height' => ['nullable', 'integer', 'min:480', 'max:1080'],
        ]);

        $user = $request->user();
        $resolver = app(WorkspaceContextResolver::class);
        $workspaceId = trim((string) ($validated['workspace_id'] ?? $resolver->activeWorkspaceId($request, $user)));
        if ($workspaceId !== '' && $user && ! $user->canAccessWorkspaceId($workspaceId)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki akses ke workspace ini.'], 403);
        }

        $requestedSession = trim((string) ($validated['session_name'] ?? ''));
        $tebarHandle = ltrim(trim((string) ($validated['tebar_username'] ?? '')), '@');
        $proxyToUse = $validated['proxy'] ?? null;

        if ($requestedSession !== '') {
            $sessionName = $this->aiograpi->sanitizeSessionName($requestedSession);
            $existing = InstagramConnection::query()->where('session_name', $sessionName)->first();
            if ($existing) {
                $existingWs = trim((string) ($existing->workspace_id ?? ''));
                if ($existingWs !== '' && $workspaceId !== '' && $existingWs !== $workspaceId) {
                    return response()->json(['ok' => false, 'message' => 'Session milik workspace lain.'], 403);
                }
                if (! $proxyToUse && $existing->proxy) {
                    $proxyToUse = $existing->proxy;
                }
            }
        } else {
            $baseSeed = $tebarHandle !== '' ? 'ig_'.$tebarHandle : 'ig_'.Str::lower(Str::random(8));
            $sessionName = $this->aiograpi->sanitizeSessionName($baseSeed);
            if (InstagramConnection::query()->where('session_name', $sessionName)->exists()) {
                $sessionName = $this->aiograpi->sanitizeSessionName($sessionName.'_'.Str::lower(Str::random(4)));
            }
        }

        try {
            $ticketData = $this->aiograpi->createBrowserLoginTicket(
                $sessionName,
                $proxyToUse,
                120,
                (int) ($validated['width'] ?? 1024),
                (int) ($validated['height'] ?? 768),
            );
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json($ticketData);
    }

    /**
     * Connect an Instagram account via Aiograpi (`sessionid`, `browser_login`, `import_json`, `import_file`, or admin `server_session`).
     * Supports linking with an existing Tebar account (`tebar_account_id`) so the account has 2 connections.
     */
    public function connect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:sessionid,import_json,import_file,server_session,browser_login'],
            'session_name' => ['nullable', 'string', 'max:120'],
            'workspace_id' => ['nullable', 'string', 'max:120'],
            'tebar_account_id' => ['nullable', 'string', 'max:120'],
            'tebar_username' => ['nullable', 'string', 'max:120'],
            'sessionid' => ['nullable', 'string', 'max:1000'],
            'proxy' => ['nullable', 'string', 'max:255'],
            'settings_json' => ['nullable', 'string', 'max:250000'],
            'session_file' => ['nullable', 'file', 'max:2048'],
            'override_app_version' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $mode = $validated['mode'];
        if ($mode === 'server_session' && ! $user?->isAdmin()) {
            return response()->json([
                'ok' => false,
                'message' => 'Hanya Administrator yang dapat menghubungkan sesi dari server.',
            ], 403);
        }

        $resolver = app(WorkspaceContextResolver::class);
        $workspaceId = trim((string) ($validated['workspace_id'] ?? $resolver->activeWorkspaceId($request, $user)));
        if ($workspaceId !== '' && $user && ! $user->canAccessWorkspaceId($workspaceId)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki akses ke workspace ini.'], 403);
        }

        $tebarAccountId = trim((string) ($validated['tebar_account_id'] ?? ''));
        $tebarHandle = ltrim(trim((string) ($validated['tebar_username'] ?? '')), '@');

        $rawSessionName = trim((string) ($validated['session_name'] ?? ''));
        if ($rawSessionName === '' && $mode !== 'server_session') {
            $seed = $tebarHandle !== '' ? $tebarHandle : Str::lower(Str::random(8));
            $rawSessionName = 'ig_'.$seed;
        }

        $sessionName = $this->aiograpi->sanitizeSessionName($rawSessionName);
        if ($mode === 'server_session' && trim((string) ($validated['session_name'] ?? '')) === '') {
            return response()->json(['ok' => false, 'message' => 'Pilih session yang tersedia di server Aiograpi.'], 422);
        }

        if ($mode === 'server_session') {
            $conflict = $this->findWorkspaceConflict($sessionName, null, $workspaceId, true, $tebarAccountId);
            if ($conflict !== null) {
                return response()->json(['ok' => false, 'message' => $conflict], 422);
            }
        }

        try {
            $authResult = match ($mode) {
                'sessionid' => $this->handleSessionIdConnect($validated, $sessionName),
                'browser_login' => $this->handleBrowserLoginConnect($validated, $sessionName),
                'import_json' => $this->handleImportJsonConnect($validated, $sessionName),
                'import_file' => $this->handleImportFileConnect($request, $validated, $sessionName),
                'server_session' => $this->aiograpi->attachServerSession($sessionName),
            };
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $conflictAfter = $this->findWorkspaceConflict(
            $authResult['session_name'],
            $authResult['ig_user_id'] ?? null,
            $workspaceId,
            $mode === 'server_session',
            $tebarAccountId
        );
        if ($conflictAfter !== null) {
            return response()->json(['ok' => false, 'message' => $conflictAfter], 422);
        }

        // Persist connection locally; reuse existing row if session_name or tebar_account_id already exists
        $conn = InstagramConnection::query()
            ->where('session_name', $authResult['session_name'])
            ->first();

        if (! $conn && $tebarAccountId !== '') {
            $conn = InstagramConnection::query()
                ->where('tebar_account_id', $tebarAccountId)
                ->when($workspaceId !== '', fn ($q) => $q->where('workspace_id', $workspaceId))
                ->first();
        }

        $proxy = trim((string) ($validated['proxy'] ?? ''));

        $attrs = [
            'user_id' => $user ? (int) $user->id : null,
            'workspace_id' => $workspaceId !== '' ? $workspaceId : null,
            'tebar_account_id' => $tebarAccountId !== '' ? $tebarAccountId : ($conn?->tebar_account_id),
            'session_name' => $authResult['session_name'],
            'ig_user_id' => $authResult['ig_user_id'],
            'username' => $authResult['username'] ?: ($tebarHandle !== '' ? $tebarHandle : $conn?->username),
            'display_name' => $authResult['display_name'],
            'avatar_url' => $authResult['avatar_url'],
            'login_method' => $mode,
            'proxy' => $proxy !== '' ? $proxy : ($conn?->proxy ?: null),
            'session_settings' => $authResult['session_settings'],
            'status' => 'active',
            'last_error' => null,
            'suspended_reason' => null,
            'cooldown_until' => null,
            'connected_at' => now(),
        ];

        if ($conn) {
            $conn->update($attrs);
        } else {
            $conn = InstagramConnection::query()->create($attrs);
        }

        Cache::flush();

        return response()->json([
            'ok' => true,
            'connection_id' => $conn->id,
            'session_name' => $conn->session_name,
            'username' => $conn->username,
            'display_name' => $conn->display_name,
            'tebar_account_id' => $conn->tebar_account_id,
            'message' => $conn->tebar_account_id
                ? 'Koneksi Aiograpi berhasil ditautkan (sekarang memiliki 2 koneksi: Tebar API & Aiograpi).'
                : 'Akun Instagram berhasil dihubungkan via Aiograpi.',
        ], 201);
    }

    /**
     * Refresh Instagram profile & exported session settings from Aiograpi server.
     */
    public function sync(Request $request, InstagramConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        // First probe GET /api/session/check for instant detection of LoginRequired / ChallengeRequired / AccountSuspended
        $health = $this->aiograpi->checkSessionHealth($connection->session_name);
        if ($health['relogin_required'] || $health['challenge_required'] || $health['suspended']) {
            $issue = [
                'error_type' => (string) ($health['error_type'] ?: ($health['suspended'] ? 'AccountSuspended' : ($health['challenge_required'] ? 'ChallengeRequired' : 'LoginRequired'))),
                'detail' => (string) ($health['detail'] ?: 'Sesi Instagram memerlukan verifikasi atau login ulang.'),
                'relogin_required' => $health['relogin_required'],
                'challenge_required' => $health['challenge_required'],
                'suspended' => $health['suspended'],
            ];
            $updated = $this->aiograpi->handleDetectedSessionIssue($connection->session_name, $issue, 'session_check');
            Cache::flush();

            return response()->json([
                'ok' => false,
                'status' => $updated?->status ?? ($health['suspended'] ? 'suspended' : 'expired'),
                'relogin_required' => $health['relogin_required'],
                'challenge_required' => $health['challenge_required'],
                'suspended' => $health['suspended'],
                'error_type' => $issue['error_type'],
                'message' => $updated?->last_error ?: $issue['detail'],
            ], 422);
        }

        try {
            $data = $this->aiograpi->attachServerSession($connection->session_name, $connection->proxy);
            $connection->update([
                'ig_user_id' => ($health['user_id'] ?: $data['ig_user_id']) ?: $connection->ig_user_id,
                'username' => ($health['username'] ?: $data['username']) ?: $connection->username,
                'display_name' => $data['display_name'] ?: $connection->display_name,
                'avatar_url' => $data['avatar_url'] ?: $connection->avatar_url,
                'session_settings' => $data['session_settings'] ?: $connection->session_settings,
                'status' => 'active',
                'last_error' => null,
                'suspended_reason' => null,
                'cooldown_until' => null,
            ]);
            Cache::flush();

            return response()->json([
                'ok' => true,
                'status' => 'active',
                'relogin_required' => false,
                'challenge_required' => false,
                'suspended' => false,
                'message' => 'Sesi Instagram (@'.($connection->username ?: $connection->session_name).') aktif dan berhasil disinkronkan.',
            ]);
        } catch (Throwable $e) {
            $restriction = AiograpiService::classifyRestriction($e->getMessage());
            $status = ($restriction && $restriction['type'] === 'suspended') ? 'suspended' : 'expired';
            $connection->update([
                'status' => $status,
                'last_error' => $restriction ? $restriction['guide'] : $e->getMessage(),
                'suspended_reason' => $restriction ? mb_substr($e->getMessage(), 0, 240) : $connection->suspended_reason,
                'cooldown_until' => $restriction && in_array($restriction['type'], ['suspended', 'challenge', 'login'], true)
                    ? now()->addHours(24)
                    : $connection->cooldown_until,
            ]);
            Cache::flush();

            return response()->json([
                'ok' => false,
                'status' => $status,
                'message' => $restriction
                    ? $restriction['short'].': '.$restriction['guide']
                    : 'Sesi Aiograpi bermasalah: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * Save or clear a dedicated residential/mobile proxy URL for an Aiograpi connection.
     */
    public function updateProxy(Request $request, InstagramConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'proxy' => ['nullable', 'string', 'max:255'],
        ]);

        $proxy = trim((string) ($validated['proxy'] ?? ''));
        if ($proxy !== '' && ! preg_match('/^(https?|socks5h?):\/\//i', $proxy)) {
            return response()->json([
                'ok' => false,
                'message' => 'Format proxy tidak valid. Gunakan awalan http://, https://, atau socks5:// (misal http://user:pass@ip:port).',
            ], 422);
        }

        $connection->update([
            'proxy' => $proxy !== '' ? $proxy : null,
        ]);
        Cache::flush();

        return response()->json([
            'ok' => true,
            'has_proxy' => $proxy !== '',
            'message' => $proxy !== ''
                ? 'Proxy tetap berhasil disimpan dan akan otomatis dipakai pada setiap request DM/Follow/Sync akun ini.'
                : 'Proxy dihapus dari koneksi ini.',
        ]);
    }

    /**
     * Export session settings JSON for download/backup or forwarding.
     */
    public function exportSession(Request $request, InstagramConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $liveSettings = $this->aiograpi->exportSession($connection->session_name);
        if (is_array($liveSettings)) {
            $connection->update(['session_settings' => $liveSettings]);
        }

        $settings = $liveSettings ?: $connection->session_settings;
        if (! is_array($settings)) {
            return response()->json([
                'ok' => false,
                'message' => 'Data session belum tersedia dari server Aiograpi.',
            ], 404);
        }

        return response()->json([
            'ok' => true,
            'session_name' => $connection->session_name,
            'settings' => $settings,
        ]);
    }

    /**
     * Link or unlink a standalone Aiograpi connection to a Tebar Instagram account ID.
     */
    public function linkTebar(Request $request, InstagramConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'tebar_account_id' => ['nullable', 'string', 'max:120'],
        ]);

        $tebarId = trim((string) ($validated['tebar_account_id'] ?? ''));
        $connection->update([
            'tebar_account_id' => $tebarId !== '' ? $tebarId : null,
        ]);
        Cache::flush();

        return response()->json([
            'ok' => true,
            'message' => $tebarId !== ''
                ? 'Berhasil ditautkan dengan akun Tebar (2 koneksi aktif).'
                : 'Tautan akun Tebar dilepas.',
        ]);
    }

    /**
     * Move an Aiograpi connection to another workspace.
     */
    public function moveWorkspace(Request $request, InstagramConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'workspace_id' => ['required', 'string', 'max:120'],
        ]);

        $targetWs = trim((string) $validated['workspace_id']);
        $user = $request->user();
        if ($user && ! $user->canAccessWorkspaceId($targetWs)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki akses ke workspace tujuan.'], 403);
        }

        $connection->update(['workspace_id' => $targetWs]);
        Cache::flush();

        return response()->json(['ok' => true, 'message' => 'Akun Instagram berhasil dipindahkan.']);
    }

    /**
     * Disconnect an Aiograpi Instagram connection (optionally deletes the remote session file when `?delete_remote=1`).
     */
    public function destroy(Request $request, InstagramConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $label = $connection->display_name ?: ($connection->username ? '@'.$connection->username : $connection->session_name);
        if ($request->boolean('delete_remote')) {
            $this->aiograpi->deleteSession($connection->session_name);
        }
        $connection->delete();
        Cache::flush();

        return response()->json([
            'ok' => true,
            'message' => "Koneksi Aiograpi untuk {$label} diputuskan.",
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function handleSessionIdConnect(array $validated, string $sessionName): array
    {
        $sessionId = trim((string) ($validated['sessionid'] ?? ''));
        if ($sessionId === '') {
            throw new \InvalidArgumentException('Cookie sessionid Instagram wajib diisi.');
        }

        return $this->aiograpi->loginBySessionId($sessionId, $sessionName, $validated['proxy'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function handleBrowserLoginConnect(array $validated, string $sessionName): array
    {
        if (trim((string) ($validated['session_name'] ?? '')) === '') {
            throw new \InvalidArgumentException('Nama session hasil browser login tidak ditemukan.');
        }

        return $this->aiograpi->attachServerSession($sessionName, $validated['proxy'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function handleImportJsonConnect(array $validated, string $sessionName): array
    {
        $raw = trim((string) ($validated['settings_json'] ?? ''));
        if ($raw === '') {
            throw new \InvalidArgumentException('Tempel isi JSON session terlebih dahulu.');
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Format JSON session tidak valid.');
        }

        $targetSession = isset($decoded['session_name']) && is_string($decoded['session_name']) && trim($decoded['session_name']) !== ''
            ? $this->aiograpi->sanitizeSessionName($decoded['session_name'])
            : $sessionName;

        return $this->aiograpi->importSessionJson(
            $targetSession,
            $decoded,
            (bool) ($validated['override_app_version'] ?? false)
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function handleImportFileConnect(Request $request, array $validated, string $sessionName): array
    {
        $file = $request->file('session_file');
        if (! $file || ! $file->isValid()) {
            throw new \InvalidArgumentException('Pilih file .json session yang valid.');
        }

        $contents = (string) file_get_contents($file->getRealPath() ?: $file->getPathname());
        $decoded = json_decode($contents, true);
        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Isi file bukan JSON session yang valid.');
        }

        $targetSession = isset($decoded['session_name']) && is_string($decoded['session_name']) && trim($decoded['session_name']) !== ''
            ? $this->aiograpi->sanitizeSessionName($decoded['session_name'])
            : $sessionName;

        return $this->aiograpi->importSessionFile(
            $targetSession,
            $contents,
            $file->getClientOriginalName() ?: 'session.json',
            (bool) ($validated['override_app_version'] ?? false)
        );
    }

    private function canManage(Request $request, InstagramConnection $connection): bool
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $ws = trim((string) ($connection->workspace_id ?? ''));
        if ($ws !== '' && $user->canAccessWorkspaceId($ws)) {
            return true;
        }

        return $connection->user_id !== null && (int) $connection->user_id === (int) $user->id;
    }

    /**
     * Ensure a server session (or Instagram account) can only belong to 1 workspace.
     */
    private function findWorkspaceConflict(
        string $sessionName,
        ?string $igUserId,
        string $targetWorkspaceId,
        bool $isServerAttach,
        string $tebarAccountId = ''
    ): ?string {
        $existing = InstagramConnection::query()
            ->where('session_name', $sessionName)
            ->first();

        if ($existing) {
            $existingWs = trim((string) ($existing->workspace_id ?? ''));
            if ($existingWs !== $targetWorkspaceId && ($existingWs !== '' || $targetWorkspaceId !== '')) {
                $wsLabel = $this->resolveWorkspaceLabel($existingWs);

                return "Session '{$sessionName}' sudah terhubung di workspace {$wsLabel}. Satu session hanya bisa terhubung ke 1 workspace.";
            }

            if ($isServerAttach && ! ($tebarAccountId !== '' && trim((string) $existing->tebar_account_id) === '')) {
                $wsLabel = $this->resolveWorkspaceLabel($existingWs);

                return "Session '{$sessionName}' sudah terhubung di workspace {$wsLabel}.";
            }
        }

        $cleanIgId = trim((string) $igUserId);
        if ($cleanIgId !== '') {
            $otherByIg = InstagramConnection::query()
                ->where('ig_user_id', $cleanIgId)
                ->where('session_name', '!=', $sessionName)
                ->first();

            if ($otherByIg) {
                $otherWs = trim((string) ($otherByIg->workspace_id ?? ''));
                if ($otherWs !== $targetWorkspaceId) {
                    $wsLabel = $this->resolveWorkspaceLabel($otherWs);
                    $handle = $otherByIg->username ? '@'.$otherByIg->username : $otherByIg->session_name;

                    return "Akun Instagram {$handle} sudah terhubung di workspace {$wsLabel}. Satu akun hanya bisa terhubung ke 1 workspace.";
                }
            }
        }

        return null;
    }

    private function resolveWorkspaceLabel(string $workspaceId): string
    {
        if ($workspaceId === '') {
            return 'Workspace Utama';
        }
        if (Schema::hasTable('workspaces')) {
            $name = Workspace::query()->whereKey($workspaceId)->value('name');
            if (is_string($name) && trim($name) !== '') {
                return '"'.$name.'"';
            }
        }

        return $workspaceId;
    }
}
