<?php

namespace App\Http\Controllers;

use App\Models\ConnectInvite;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use App\Services\GowaService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class WhatsappController extends Controller
{
    public function __construct(
        private readonly GowaService $gowaService,
    ) {}

    /**
     * Register a new GOWA device and return its QR code for the active workspace.
     */
    public function startConnect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:100'],
            'workspace_id' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $resolver = app(WorkspaceContextResolver::class);
        $workspaceId = trim((string) ($validated['workspace_id'] ?? $resolver->activeWorkspaceId($request, $user)));

        if ($workspaceId !== '' && $user && ! $user->canAccessWorkspaceId($workspaceId)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki akses ke workspace ini.'], 403);
        }

        try {
            $res = $this->gowaService->createDeviceAndQr(
                $user ? (int) $user->id : null,
                $workspaceId,
                $validated['label'] ?? null
            );

            return response()->json([
                'ok' => true,
                'connection_id' => $res['connection']->id,
                'device_id' => $res['connection']->device_id,
                'qr_link' => $res['qr_link'],
                'qr_duration' => $res['qr_duration'],
            ], 201);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Refresh QR code for a pending/disconnected WhatsApp connection.
     */
    public function refreshQr(Request $request, WhatsappConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        try {
            $res = $this->gowaService->refreshQr($connection);

            return response()->json([
                'ok' => true,
                'qr_link' => $res['qr_link'],
                'qr_duration' => $res['qr_duration'],
            ]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Request a WhatsApp pairing code for phone number login.
     */
    public function requestPairingCode(Request $request, WhatsappConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ]);

        try {
            $code = $this->gowaService->requestPairingCode($connection, (string) $validated['phone']);

            return response()->json([
                'ok' => true,
                'pair_code' => $code,
            ]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Poll GOWA device status and update local WhatsappConnection.
     */
    public function checkStatus(Request $request, WhatsappConnection $connection): JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $fresh = $this->gowaService->syncDeviceStatus($connection);
        if ($fresh->status === 'active') {
            Cache::flush();
        }

        return response()->json([
            'ok' => true,
            'status' => $fresh->status,
            'connected' => $fresh->status === 'active',
            'phone' => $fresh->phone,
            'display_name' => $fresh->display_name,
        ]);
    }

    /**
     * Disconnect & remove a WhatsApp connection.
     */
    public function availableNewsletters(Request $request): JsonResponse
    {
        if (! \App\Models\WhatsappNewsletter::tableReady()) {
            return response()->json(['ok' => true, 'newsletters' => []]);
        }

        $workspaceId = $this->activeWorkspaceId($request);
        $connections = WhatsappConnection::query()
            ->accessibleBy($request->user(), $workspaceId)
            ->where('status', 'active')
            ->get();

        $existingJids = \App\Models\WhatsappNewsletter::query()
            ->when($workspaceId !== null, fn ($q) => $q->where('workspace_id', $workspaceId))
            ->pluck('newsletter_jid')
            ->all();

        $items = [];
        foreach ($connections as $conn) {
            foreach ($this->gowaService->listAdminNewsletters($conn) as $nl) {
                $items[] = [
                    'connection_id' => $conn->id,
                    'device_label' => $conn->display_name ?: ($conn->phone ? '+'.$conn->phone : 'WhatsApp'),
                    'newsletter_jid' => $nl['id'],
                    'name' => $nl['name'],
                    'role' => $nl['role'],
                    'avatar_url' => $nl['avatar_url'] ?? null,
                    'already_added' => in_array($nl['id'], $existingJids, true),
                ];
            }
        }

        return response()->json(['ok' => true, 'newsletters' => $items]);
    }

    public function storeNewsletter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'connection_id' => ['required', 'integer', 'exists:whatsapp_connections,id'],
            'newsletter_jid' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:190'],
            'avatar_url' => ['nullable', 'string', 'max:512'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);
        $conn = WhatsappConnection::query()
            ->accessibleBy($request->user(), $workspaceId)
            ->whereKey($validated['connection_id'])
            ->firstOrFail();

        $exists = \App\Models\WhatsappNewsletter::query()
            ->where('workspace_id', $workspaceId ?? $conn->workspace_id)
            ->where('newsletter_jid', $validated['newsletter_jid'])
            ->exists();

        if ($exists) {
            return response()->json(['ok' => false, 'message' => 'Newsletter ini sudah terhubung di workspace ini.'], 422);
        }

        $nl = \App\Models\WhatsappNewsletter::query()->create([
            'workspace_id' => $workspaceId ?? $conn->workspace_id,
            'whatsapp_connection_id' => $conn->id,
            'newsletter_jid' => $validated['newsletter_jid'],
            'name' => $validated['name'],
            'avatar_url' => $validated['avatar_url'] ?? null,
        ]);
        Cache::flush();

        return response()->json(['ok' => true, 'newsletter' => $nl], 201);
    }

    public function destroyNewsletter(Request $request, \App\Models\WhatsappNewsletter $newsletter): RedirectResponse|JsonResponse
    {
        $workspaceId = $this->activeWorkspaceId($request);
        $allowed = \App\Models\WhatsappNewsletter::query()
            ->accessibleBy($request->user(), $workspaceId)
            ->whereKey($newsletter->id)
            ->exists();

        if (! $allowed) {
            abort(403);
        }

        $newsletter->delete();
        Cache::flush();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('status', 'WA Newsletter berhasil diputuskan.');
    }

    public function moveWorkspace(Request $request, WhatsappConnection $connection): JsonResponse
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
        if (\App\Models\WhatsappConversation::tableReady()) {
            \App\Models\WhatsappConversation::query()
                ->where('whatsapp_connection_id', $connection->id)
                ->update(['workspace_id' => $targetWs]);
        }
        if (\App\Models\WhatsappNewsletter::tableReady()) {
            \App\Models\WhatsappNewsletter::query()
                ->where('whatsapp_connection_id', $connection->id)
                ->update(['workspace_id' => $targetWs]);
        }
        Cache::flush();

        return response()->json(['ok' => true, 'message' => 'Akun WhatsApp berhasil dipindahkan.']);
    }

    private function activeWorkspaceId(Request $request): ?string
    {
        $ws = $request->session()->get('tebar_profile_id')
            ?? $request->session()->get('active_workspace_id')
            ?? $request->user()?->tebar_workspace_id;

        return is_string($ws) && trim($ws) !== '' ? trim($ws) : null;
    }

    public function destroy(Request $request, WhatsappConnection $connection): RedirectResponse|JsonResponse
    {
        if (! $this->canManage($request, $connection)) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
            }
            abort(403);
        }

        $label = $connection->display_name ?: $connection->device_id;
        $this->gowaService->disconnectDevice($connection);
        Cache::flush();

        $msg = "Akun WhatsApp {$label} diputuskan.";
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg]);
        }

        return redirect()->route('akun.index', ['refresh' => 1])->with('toast', $msg);
    }

    /**
     * List existing devices from GOWA server (Admin only).
     */
    public function listGowaDevices(Request $request): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            return response()->json(['ok' => false, 'message' => 'Hanya Administrator yang dapat mengakses daftar device GOWA.'], 403);
        }

        $res = $this->gowaService->listServerDevices();

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Attach an existing GOWA device into the active workspace (Admin only).
     */
    public function attachExistingDevice(Request $request): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            return response()->json(['ok' => false, 'message' => 'Hanya Administrator yang dapat mengambil akun dari GOWA.'], 403);
        }

        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:120'],
            'workspace_id' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $workspaceId = trim((string) ($validated['workspace_id'] ?? app(WorkspaceContextResolver::class)->activeWorkspaceId($request, $user)));

        try {
            $conn = $this->gowaService->attachExistingDevice(
                (string) $validated['device_id'],
                $user ? (int) $user->id : null,
                $workspaceId
            );
            Cache::flush();

            return response()->json([
                'ok' => true,
                'connection_id' => $conn->id,
                'message' => "Akun WhatsApp {$conn->display_name} berhasil dihubungkan ke workspace.",
            ], 201);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Create a shareable remote connect link for another device/computer without requiring Tebar login.
     */
    public function createInvite(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['nullable', 'in:whatsapp'],
            'workspace_id' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $resolver = app(WorkspaceContextResolver::class);
        $workspaceId = trim((string) ($validated['workspace_id'] ?? $resolver->activeWorkspaceId($request, $user)));

        if ($workspaceId !== '' && $user && ! $user->canAccessWorkspaceId($workspaceId)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak memiliki akses ke workspace ini.'], 403);
        }

        $invite = ConnectInvite::query()->create([
            'token' => Str::random(32),
            'user_id' => $user ? (int) $user->id : null,
            'workspace_id' => $workspaceId !== '' ? $workspaceId : null,
            'platform' => (string) ($validated['platform'] ?? 'whatsapp'),
            'status' => 'pending',
            'expires_at' => now()->addHours(24),
        ]);

        return response()->json([
            'ok' => true,
            'token' => $invite->token,
            'url' => route('connect.invite.show', ['token' => $invite->token]),
            'expires_at' => $invite->expires_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
        ], 201);
    }

    /**
     * Public remote connect page (`/connect/{token}`) — accessible on another HP/computer without login.
     */
    public function showPublicInvite(string $token): View
    {
        $invite = ConnectInvite::query()->where('token', $token)->first();
        $invalid = ! $invite || $invite->isExpired();

        $workspaceName = 'Workspace Utama';
        if ($invite && $invite->workspace_id && Schema::hasTable('workspaces')) {
            $ws = Workspace::query()->find($invite->workspace_id);
            if ($ws) {
                $workspaceName = (string) $ws->name;
            }
        }

        return view('connect-invite', [
            'invite' => $invite,
            'invalid' => $invalid,
            'workspaceName' => $workspaceName,
        ]);
    }

    /**
     * Public endpoint: start WhatsApp QR session from a valid remote connect link.
     */
    public function startInviteConnect(Request $request, string $token): JsonResponse
    {
        $invite = ConnectInvite::query()->where('token', $token)->first();
        if (! $invite || $invite->isExpired()) {
            return response()->json(['ok' => false, 'message' => 'Link undangan tidak valid atau sudah kadaluarsa.'], 404);
        }

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $res = $this->gowaService->createDeviceAndQr(
                $invite->user_id,
                $invite->workspace_id,
                $validated['label'] ?? null
            );

            $invite->update(['device_id' => $res['connection']->device_id]);

            return response()->json([
                'ok' => true,
                'connection_id' => $res['connection']->id,
                'device_id' => $res['connection']->device_id,
                'qr_link' => $res['qr_link'],
                'qr_duration' => $res['qr_duration'],
            ], 201);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Public endpoint: poll WhatsApp connection status for a remote connect link.
     */
    public function checkInviteStatus(string $token): JsonResponse
    {
        $invite = ConnectInvite::query()->where('token', $token)->first();
        if (! $invite || $invite->isExpired() || ! $invite->device_id) {
            return response()->json(['ok' => false, 'connected' => false, 'status' => 'pending']);
        }

        $conn = WhatsappConnection::query()->where('device_id', $invite->device_id)->first();
        if (! $conn) {
            return response()->json(['ok' => false, 'connected' => false, 'status' => 'pending']);
        }

        $fresh = $this->gowaService->syncDeviceStatus($conn);
        if ($fresh->status === 'active') {
            $invite->update(['status' => 'connected']);
            Cache::flush();
        }

        return response()->json([
            'ok' => true,
            'connected' => $fresh->status === 'active',
            'status' => $fresh->status,
            'phone' => $fresh->phone,
            'display_name' => $fresh->display_name,
        ]);
    }

    /**
     * Public endpoint: request pairing code for a remote connect link.
     */
    public function requestInvitePairingCode(Request $request, string $token): JsonResponse
    {
        $invite = ConnectInvite::query()->where('token', $token)->first();
        if (! $invite || $invite->isExpired() || ! $invite->device_id) {
            return response()->json(['ok' => false, 'message' => 'Sesi QR belum dimulai atau link kadaluarsa.'], 404);
        }

        $conn = WhatsappConnection::query()->where('device_id', $invite->device_id)->first();
        if (! $conn) {
            return response()->json(['ok' => false, 'message' => 'Device tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ]);

        try {
            $code = $this->gowaService->requestPairingCode($conn, (string) $validated['phone']);

            return response()->json(['ok' => true, 'pair_code' => $code]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    private function canManage(Request $request, WhatsappConnection $connection): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        if ($connection->workspace_id) {
            return $user->canAccessWorkspaceId((string) $connection->workspace_id);
        }

        return (int) $connection->user_id === (int) $user->id;
    }
}
