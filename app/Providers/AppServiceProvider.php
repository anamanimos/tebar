<?php

namespace App\Providers;

use App\Services\AiograpiService;
use App\Services\TebarAccountService;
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
            $sessionKey = $request->hasSession() ? $request->session()->get('tebar_api_key') : null;
            $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;

            $user = Auth::user();
            $resolver = app(WorkspaceContextResolver::class);
            $activeId = $resolver->activeWorkspaceId($request, $user);

            $workspaceService = app(TebarWorkspaceService::class);
            $wsPayload = $workspaceService->listWorkspaces($overrideKey, false);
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
                'source' => $wsPayload['source'],
            ]);

            $view->with('igApiStatus', app(AiograpiService::class)->topbarHealthStatus());

            $viewData = $view->getData();
            if (isset($viewData['payload']['accounts']) && is_array($viewData['payload']['accounts'])) {
                $sidebarAccounts = $viewData['payload']['accounts'];
            } else {
                try {
                    $sidebarPayload = app(TebarAccountService::class)->listAccounts(
                        $overrideKey,
                        $activeWorkspace ? (string) $activeWorkspace['id'] : ($activeId !== '' ? $activeId : null),
                        false
                    );
                    $sidebarAccounts = is_array($sidebarPayload['accounts'] ?? null) ? $sidebarPayload['accounts'] : [];
                } catch (\Throwable) {
                    $sidebarAccounts = [];
                }
            }

            $view->with('sidebarAccounts', array_values($sidebarAccounts));
        });
    }
}
