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
     * Workspace management page (/workspace) showing workspaces accessible to the current user.
     */
    public function index(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;
        $forceRefresh = $request->boolean('refresh');

        $payload = $this->workspaceService->listWorkspaces($overrideKey, $forceRefresh, $request->user());

        return view('workspace', [
            'payload' => $payload,
            'activeNav' => 'workspace',
        ]);
    }

    /**
     * Switch the active workspace stored in session (enforcing workspace membership/access).
     */
    public function switchWorkspace(Request $request): RedirectResponse|JsonResponse
    {
        $profileId = trim((string) $request->input('profile_id', ''));
        $user = $request->user();

        if ($profileId === '') {
            if ($user && ! $user->isAdmin()) {
                $msg = 'Pilih workspace yang Anda miliki atau akses.';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $msg], 403);
                }

                return redirect()->back()->with('toast', $msg);
            }

            $request->session()->forget('tebar_profile_id');

            return redirect()->back(fallback: route('home'))->with('toast', 'Menampilkan semua workspace.');
        }

        if ($user && Schema::hasTable('workspaces') && ! $user->canAccessWorkspaceId($profileId)) {
            $msg = 'Anda tidak memiliki hak akses ke workspace tersebut.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 403);
            }

            return redirect()->back()->with('toast', $msg);
        }

        $request->session()->put('tebar_profile_id', $profileId);

        $name = trim((string) $request->input('workspace_name', 'Workspace'));
        $redirectTo = (string) $request->input('redirect_to', '');

        if ($redirectTo === 'akun') {
            return redirect()->route('akun.index')->with('toast', "Beralih ke workspace {$name}.");
        }

        return redirect()->back(fallback: route('home'))->with('toast', "Beralih ke workspace {$name}.");
    }

    /**
     * Create a new workspace (+ Buat workspace).
     */
    public function store(Request $request): RedirectResponse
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

            return redirect()->back()->with('toast', $msg);
        }

        if (! empty($res['workspace']['id'])) {
            $request->session()->put('tebar_profile_id', (string) $res['workspace']['id']);
        }

        return redirect()->back(fallback: route('workspace.index'))
            ->with('toast', "Workspace \"{$validated['name']}\" berhasil dibuat.");
    }

    /**
     * Rename/update a workspace (Owner or Admin only).
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'external_id' => ['nullable', 'string', 'max:128'],
        ]);

        $ws = Workspace::query()->find($id);
        $user = $request->user();
        if ($ws && $user && ! $ws->canBeManagedBy($user)) {
            abort(403, 'Anda tidak memiliki hak untuk mengubah workspace ini.');
        }

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->updateWorkspace($id, $validated, $overrideKey, $user);
        if (! $res['ok']) {
            return redirect()->back()->with('toast', $res['error']['message'] ?? 'Gagal memperbarui workspace.');
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', "Workspace \"{$validated['name']}\" diperbarui.");
    }

    /**
     * Delete a workspace (Owner or Admin only).
     */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        $ws = Workspace::query()->find($id);
        $user = $request->user();
        if ($ws && $user && ! $ws->canBeManagedBy($user)) {
            abort(403, 'Anda tidak memiliki hak untuk menghapus workspace ini.');
        }

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->deleteWorkspace($id, $overrideKey, $user);
        if (! $res['ok']) {
            return redirect()->back()->with('toast', $res['error']['message'] ?? 'Gagal menghapus workspace.');
        }

        if ($request->session()->get('tebar_profile_id') === $id) {
            $request->session()->forget('tebar_profile_id');
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', 'Workspace berhasil dihapus.');
    }

    /**
     * Move an account into another workspace (POST /v1/accounts/{id}/move).
     */
    public function moveAccount(Request $request, string $accountId): RedirectResponse
    {
        $validated = $request->validate([
            'profile_id' => ['required', 'string', 'max:120'],
        ]);

        $user = $request->user();
        if ($user && ! $user->canAccessWorkspaceId($validated['profile_id'])) {
            abort(403, 'Anda tidak memiliki akses ke workspace tujuan.');
        }

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->moveAccount($accountId, $validated['profile_id'], $overrideKey, $user);
        if (! $res['ok']) {
            return redirect()->back()->with('toast', $res['error']['message'] ?? 'Gagal memindahkan akun.');
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', 'Akun berhasil dipindahkan ke workspace tujuan.');
    }

    /**
     * List members (users with access) for a workspace (Owner or Admin only).
     */
    public function members(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::query()->with(['owner:id,name,email', 'members:id,name,email'])->find($id);
        $user = $request->user();

        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }

        if (! $user || ! $ws->canBeManagedBy($user)) {
            return response()->json(['ok' => false, 'message' => 'Hanya Pemilik workspace atau Admin yang dapat mengelola anggota.'], 403);
        }

        $members = $ws->members->map(fn (User $m) => [
            'id' => $m->id,
            'name' => $m->name,
            'email' => $m->email,
            'role' => $m->pivot->role ?? 'member',
        ])->values()->all();

        $assignedIds = array_merge(
            $ws->owner_id ? [(int) $ws->owner_id] : [],
            $ws->members->pluck('id')->map(fn ($uid) => (int) $uid)->all()
        );

        $availableUsers = User::query()
            ->where('is_active', true)
            ->whereNotIn('id', $assignedIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
            ])
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'workspace' => [
                'id' => (string) $ws->id,
                'name' => $ws->name,
                'owner_name' => $ws->owner?->name ?? '-',
                'owner_email' => $ws->owner?->email ?? '',
            ],
            'members' => $members,
            'available_users' => $availableUsers,
        ]);
    }

    /**
     * Grant an existing user access to a workspace.
     */
    public function addMember(Request $request, string $id): JsonResponse
    {
        $ws = Workspace::query()->find($id);
        $acting = $request->user();

        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }

        if (! $acting || ! $ws->canBeManagedBy($acting)) {
            return response()->json(['ok' => false, 'message' => 'Hanya Pemilik workspace atau Admin yang dapat menambahkan anggota.'], 403);
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ], [
            'email.exists' => 'User dengan email tersebut belum terdaftar di aplikasi.',
        ]);

        $targetUser = User::query()->where('email', $validated['email'])->first();
        if (! $targetUser) {
            return response()->json(['ok' => false, 'message' => 'User tidak ditemukan.'], 404);
        }

        if ($ws->owner_id !== null && (int) $targetUser->id === (int) $ws->owner_id) {
            return response()->json(['ok' => false, 'message' => 'Pemilik workspace sudah memiliki akses penuh.'], 422);
        }

        if ($ws->members()->where('users.id', $targetUser->id)->exists()) {
            return response()->json(['ok' => false, 'message' => "User {$targetUser->name} sudah memiliki akses ke workspace ini."], 422);
        }

        $ws->members()->attach($targetUser->id, [
            'role' => 'member',
            'added_by' => $acting->id,
        ]);

        return $this->members($request, $id);
    }

    /**
     * Revoke a user's access from a workspace.
     */
    public function removeMember(Request $request, string $id, User $user): JsonResponse
    {
        $ws = Workspace::query()->find($id);
        $acting = $request->user();

        if (! $ws) {
            return response()->json(['ok' => false, 'message' => 'Workspace tidak ditemukan.'], 404);
        }

        if (! $acting || ! $ws->canBeManagedBy($acting)) {
            return response()->json(['ok' => false, 'message' => 'Hanya Pemilik workspace atau Admin yang dapat menghapus anggota.'], 403);
        }

        $ws->members()->detach($user->id);

        return $this->members($request, $id);
    }
}
