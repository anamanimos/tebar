<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Services\TebarWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function __construct(
        private readonly TebarWorkspaceService $workspaceService,
    ) {}

    /**
     * Workspace management page (/workspace) showing workspaces and linked accounts per workspace.
     */
    public function index(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;
        $forceRefresh = $request->boolean('refresh');

        $payload = $this->workspaceService->listWorkspaces($overrideKey, $forceRefresh);

        return view('workspace', [
            'payload' => $payload,
            'activeNav' => 'workspace',
        ]);
    }

    /**
     * Switch the active workspace stored in session (sets Tebar-Profile scope).
     */
    public function switchWorkspace(Request $request): RedirectResponse|JsonResponse
    {
        $profileId = trim((string) $request->input('profile_id', ''));
        $user = $request->user();

        if ($profileId === '') {
            $request->session()->forget('tebar_profile_id');

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => 'Menampilkan semua workspace.',
                    'redirect' => route('home'),
                ]);
            }

            return redirect()->back(fallback: route('home'))->with('toast', 'Menampilkan semua workspace.');
        }

        if ($user && Schema::hasTable('workspaces') && Workspace::query()->where('id', $profileId)->exists() && ! $user->canAccessWorkspaceId($profileId)) {
            $msg = 'Anda tidak memiliki akses ke workspace tersebut.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 403);
            }

            return redirect()->back()->with('toast', $msg);
        }

        $request->session()->put('tebar_profile_id', $profileId);

        $name = trim((string) $request->input('workspace_name', 'Workspace'));
        $redirectTo = (string) $request->input('redirect_to', '');
        $message = "Beralih ke workspace {$name}.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'redirect' => $redirectTo === 'akun' ? route('akun.index') : null,
            ]);
        }

        if ($redirectTo === 'akun') {
            return redirect()->route('akun.index')->with('toast', $message);
        }

        return redirect()->back(fallback: route('home'))->with('toast', $message);
    }

    /**
     * Create a new workspace (+ Buat workspace).
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'external_id' => ['nullable', 'string', 'max:128'],
        ]);

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->createWorkspace($validated, $overrideKey, $request->user());
        if (! $res['ok']) {
            $msg = $res['error']['message'] ?? 'Gagal membuat workspace.';

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return redirect()->back()->with('toast', $msg);
        }

        if (! empty($res['workspace']['id'])) {
            $request->session()->put('tebar_profile_id', (string) $res['workspace']['id']);
        }

        $message = "Workspace \"{$validated['name']}\" berhasil dibuat.";
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'workspace' => $res['workspace'] ?? null,
            ], 201);
        }

        return redirect()->back(fallback: route('workspace.index'))
            ->with('toast', $message);
    }

    /**
     * Synchronize local workspaces and linked accounts with the Tebar API (/v1/profiles + /v1/accounts).
     */
    public function sync(Request $request): RedirectResponse|JsonResponse
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->syncWorkspaces($overrideKey, $request->user());
        if (! ($res['ok'] ?? false)) {
            $msg = $res['error']['message'] ?? $res['message'] ?? 'Gagal menyinkronkan workspace dengan API Tebar.';
            $status = (int) ($res['status'] ?? 422);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $msg,
                    'error' => $res['error'] ?? null,
                ], $status);
            }

            return redirect()->back()->with('toast', $msg);
        }

        $activeProfileId = trim((string) $request->session()->get('tebar_profile_id', ''));
        if ($activeProfileId !== '') {
            if (! empty($res['relinked_ids'][$activeProfileId])) {
                $request->session()->put('tebar_profile_id', (string) $res['relinked_ids'][$activeProfileId]);
            } elseif (in_array($activeProfileId, $res['removed_ids'] ?? [], true)) {
                $request->session()->forget('tebar_profile_id');
            }
        }

        $message = $res['message'] ?? 'Sinkronisasi workspace dengan API Tebar berhasil.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'stats' => $res['stats'] ?? [],
                'warnings' => $res['warnings'] ?? [],
                'payload' => $res['payload'] ?? null,
            ]);
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', $message);
    }

    /**
     * Rename/update a workspace.
     */
    public function update(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'external_id' => ['nullable', 'string', 'max:128'],
        ]);

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->updateWorkspace($id, $validated, $overrideKey, $request->user());
        if (! $res['ok']) {
            $msg = $res['error']['message'] ?? 'Gagal memperbarui workspace.';
            $status = (int) ($res['status'] ?? 422);

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], $status);
            }

            return redirect()->back()->with('toast', $msg);
        }

        $message = "Workspace \"{$validated['name']}\" diperbarui.";
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', $message);
    }

    /**
     * Delete a workspace.
     */
    public function destroy(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->deleteWorkspace($id, $overrideKey, $request->user());
        if (! $res['ok']) {
            $msg = $res['error']['message'] ?? 'Gagal menghapus workspace.';
            $status = (int) ($res['status'] ?? 422);

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], $status);
            }

            return redirect()->back()->with('toast', $msg);
        }

        if ($request->session()->get('tebar_profile_id') === $id) {
            $request->session()->forget('tebar_profile_id');
        }

        $message = 'Workspace berhasil dihapus.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', $message);
    }

    /**
     * Move an account into another workspace (POST /v1/accounts/{id}/move).
     */
    public function moveAccount(Request $request, string $accountId): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'profile_id' => ['required', 'string', 'max:120'],
        ]);

        $targetWsId = trim((string) $validated['profile_id']);
        $user = $request->user();
        if ($user && Schema::hasTable('workspaces') && Workspace::query()->where('id', $targetWsId)->exists() && ! $user->canAccessWorkspaceId($targetWsId)) {
            $msg = 'Anda tidak memiliki akses ke workspace tujuan.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 403);
            }

            return redirect()->back()->with('toast', $msg);
        }

        if (str_starts_with($accountId, 'wa:')) {
            $waId = (int) substr($accountId, 3);
            $wa = \App\Models\WhatsappConnection::query()->accessibleBy($user)->find($waId);
            if (! $wa) {
                $msg = 'Akun WhatsApp tidak ditemukan.';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $msg], 404);
                }

                return redirect()->back()->with('toast', $msg);
            }

            $wa->update(['workspace_id' => $targetWsId]);
            \Illuminate\Support\Facades\Cache::flush();

            $msg = 'Akun WhatsApp berhasil dipindahkan ke workspace tujuan.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'message' => $msg]);
            }

            return redirect()->back()->with('toast', $msg);
        }

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->moveAccount($accountId, $targetWsId, $overrideKey);
        if (! $res['ok']) {
            $msg = $res['error']['message'] ?? 'Gagal memindahkan akun.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return redirect()->back()->with('toast', $msg);
        }

        $msg = 'Akun berhasil dipindahkan ke workspace tujuan.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg]);
        }

        return redirect()->route('workspace.index', ['refresh' => 1])->with('toast', $msg);
    }

    /**
     * List employees (karyawan) assigned to a workspace plus assignable user candidates (Owner / Admin only).
     */
    public function members(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::query()->with(['owner:id,name,email', 'members:id,name,email'])->find($id);
        $user = $request->user();

        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }

        if (! $user || ! $ws->canBeManagedBy($user)) {
            return response()->json(['ok' => false, 'message' => 'Hanya Pemilik workspace atau Admin yang dapat mengelola karyawan.'], 403);
        }

        $members = $ws->members->map(fn (User $m) => [
            'id' => $m->id,
            'name' => $m->name,
            'email' => $m->email,
            'role' => $m->pivot->role ?? 'member',
        ])->values()->all();

        return response()->json([
            'ok' => true,
            'workspace' => [
                'id' => (string) $ws->id,
                'name' => $ws->name,
                'owner_name' => $ws->owner?->name ?? '-',
                'owner_email' => $ws->owner?->email ?? '',
            ],
            'members' => $members,
        ]);
    }

    /**
     * Add an existing user as an employee (karyawan) of a workspace.
     */
    public function addMember(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::query()->find($id);
        $acting = $request->user();

        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }

        if (! $acting || ! $ws->canBeManagedBy($acting)) {
            return response()->json(['ok' => false, 'message' => 'Hanya Pemilik workspace atau Admin yang dapat menambahkan karyawan.'], 403);
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ], [
            'email.exists' => 'User dengan email tersebut belum terdaftar di aplikasi.',
        ]);

        $targetUser = User::query()->where('email', strtolower(trim($validated['email'])))->first();
        if (! $targetUser) {
            return response()->json(['ok' => false, 'message' => 'User tidak ditemukan.'], 404);
        }

        if ($ws->owner_id !== null && (int) $targetUser->id === (int) $ws->owner_id) {
            return response()->json(['ok' => false, 'message' => 'Pemilik workspace tidak perlu ditambahkan sebagai karyawan.'], 422);
        }

        if ($ws->members()->where('users.id', $targetUser->id)->exists()) {
            return response()->json(['ok' => false, 'message' => "User {$targetUser->name} sudah menjadi karyawan di workspace ini."], 422);
        }

        $ws->members()->attach($targetUser->id, [
            'role' => 'member',
            'added_by' => $acting->id,
        ]);

        return $this->members($request, $id);
    }

    /**
     * Remove an employee (karyawan) from a workspace.
     */
    public function removeMember(Request $request, string $id, User $user): JsonResponse
    {
        $ws = Workspace::query()->find($id);
        $acting = $request->user();

        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }

        if (! $acting || ! $ws->canBeManagedBy($acting)) {
            return response()->json(['ok' => false, 'message' => 'Hanya Pemilik workspace atau Admin yang dapat menghapus karyawan.'], 403);
        }

        $ws->members()->detach($user->id);

        return $this->members($request, $id);
    }
}
