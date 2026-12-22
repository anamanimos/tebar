<?php

namespace App\Providers;

use App\Services\TebarWorkspaceService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer(['layouts.app', 'workspace'], function ($view) {
            $request = request();
            $user = Auth::user();
            $sessionKey = $request->hasSession() ? $request->session()->get('tebar_api_key') : null;
            $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

            $resolver = app(WorkspaceContextResolver::class);
            $activeId = $resolver->activeWorkspaceId($request, $user);

            $workspaceService = app(TebarWorkspaceService::class);
            $wsPayload = $workspaceService->listWorkspaces($overrideKey, false, $user);
            $workspaces = $wsPayload['workspaces'];

            $activeWorkspace = null;
            foreach ($workspaces as $ws) {
                if ($activeId !== '' && $ws['id'] === $activeId) {
                    $activeWorkspace = $ws;
                    break;
                }
            }

            if ($activeWorkspace === null && count($workspaces) > 0) {
                foreach ($workspaces as $ws) {
                    if (! empty($ws['is_default'])) {
                        $activeWorkspace = $ws;
                        break;
                    }
                }
                if ($activeWorkspace === null) {
                    $activeWorkspace = $workspaces[0];
                }
            }

            $view->with('workspaceContext', [
                'workspaces' => $workspaces,
                'active_id' => $activeWorkspace ? $activeWorkspace['id'] : '',
                'active_name' => $activeWorkspace ? $activeWorkspace['name'] : 'Workspace',
                'active_initial' => $activeWorkspace ? $activeWorkspace['initial'] : 'TB',
                'active_access_role' => $activeWorkspace ? ($activeWorkspace['access_role'] ?? 'owner') : 'owner',
                'active_can_manage' => $activeWorkspace ? (bool) ($activeWorkspace['can_manage'] ?? true) : true,
                'source' => $wsPayload['source'],
                'current_user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_admin' => $user->isAdmin(),
                ] : null,
            ]);
        });
    }
}
