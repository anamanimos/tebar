<?php

namespace App\Providers;

use App\Models\Setting;
use App\Services\TebarWorkspaceService;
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

            $activeId = $request->hasSession()
                ? (string) $request->session()->get('tebar_profile_id', '')
                : '';

            if ($activeId === '') {
                $activeId = (string) (Setting::getValue('tebar.profile_id') ?? config('services.tebar.profile_id', ''));
            }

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
        });
    }
}
