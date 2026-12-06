<?php

namespace App\Http\Controllers;

use App\Services\TebarWorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function switchWorkspace(Request $request): RedirectResponse
    {
        $profileId = trim((string) $request->input('profile_id', ''));

        if ($profileId === '') {
            $request->session()->forget('tebar_profile_id');

            return redirect()->back(fallback: route('home'))->with('toast', 'Menampilkan semua workspace.');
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

        $res = $this->workspaceService->createWorkspace($validated, $overrideKey);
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
     * Rename/update a workspace.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'external_id' => ['nullable', 'string', 'max:128'],
        ]);

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->updateWorkspace($id, $validated, $overrideKey);
        if (! $res['ok']) {
            return redirect()->back()->with('toast', $res['error']['message'] ?? 'Gagal memperbarui workspace.');
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', "Workspace \"{$validated['name']}\" diperbarui.");
    }

    /**
     * Delete a workspace.
     */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->deleteWorkspace($id, $overrideKey);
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

        $sessionKey = $request->session()->get('tebar_api_key');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

        $res = $this->workspaceService->moveAccount($accountId, $validated['profile_id'], $overrideKey);
        if (! $res['ok']) {
            return redirect()->back()->with('toast', $res['error']['message'] ?? 'Gagal memindahkan akun.');
        }

        return redirect()->route('workspace.index', ['refresh' => 1])
            ->with('toast', 'Akun berhasil dipindahkan ke workspace tujuan.');
    }
}
