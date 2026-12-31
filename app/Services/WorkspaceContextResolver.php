<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WorkspaceContextResolver
{
    /**
     * Resolve active workspace ID from session, user settings, or first accessible workspace.
     */
    public function activeWorkspaceId(?Request $request = null, ?User $user = null): string
    {
        $user = $user ?? $this->currentUser();
        $request = $request ?? request();

        $apiWorkspace = $request ? trim((string) $request->attributes->get('api_workspace_id', '')) : '';
        if ($apiWorkspace !== '') {
            if (! $user || ! Schema::hasTable('workspaces') || $user->canAccessWorkspaceId($apiWorkspace)) {
                return $apiWorkspace;
            }
        }

        $sessionProfile = ($request && $request->hasSession())
            ? trim((string) $request->session()->get('tebar_profile_id', ''))
            : '';

        if ($sessionProfile !== '') {
            if (! $user || ! Schema::hasTable('workspaces') || $user->canAccessWorkspaceId($sessionProfile)) {
                return $sessionProfile;
            }
        }

        if ($user) {
            $personalDefault = trim((string) (Setting::getValue('tebar.profile_id', '', $user->id) ?? ''));
            if ($personalDefault !== '' && (! Schema::hasTable('workspaces') || $user->canAccessWorkspaceId($personalDefault))) {
                return $personalDefault;
            }

            if (Schema::hasTable('workspaces')) {
                $first = $user->accessibleWorkspacesQuery()
                    ->orderByRaw('CASE WHEN owner_id = ? THEN 0 ELSE 1 END', [$user->id])
                    ->orderByDesc('is_default')
                    ->orderBy('created_at')
                    ->first();
                if ($first) {
                    return (string) $first->id;
                }
            }

            if (! $user->isAdmin()) {
                return '';
            }
        }

        return (string) (Setting::getValue('tebar.profile_id') ?? config('services.tebar.profile_id', ''));
    }

    /**
     * Determine which user owns the settings for the active workspace context.
     */
    public function effectiveSettingsUserId(?string $profileId = null, ?User $user = null): ?int
    {
        $user = $user ?? $this->currentUser();
        $pid = trim((string) ($profileId !== null ? $profileId : $this->activeWorkspaceId(null, $user)));

        if ($pid !== '' && Schema::hasTable('workspaces')) {
            try {
                $ws = Workspace::query()->find($pid);
                if ($ws && $ws->owner_id !== null) {
                    return (int) $ws->owner_id;
                }
            } catch (Throwable) {
                // Non-fatal fallback
            }
        }

        return $user ? (int) $user->id : null;
    }

    public function currentUser(): ?User
    {
        try {
            $u = Auth::user();

            return $u instanceof User ? $u : null;
        } catch (Throwable) {
            return null;
        }
    }
}
