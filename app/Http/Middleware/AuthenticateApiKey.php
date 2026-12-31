<?php

namespace App\Http\Middleware;

use App\Models\UserApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    /**
     * Authenticate stateless API v1 requests via Bearer token or X-API-Key header.
     */
    public function handle(Request $request, Closure $next, ?string $requiredScope = null): Response
    {
        // Force JSON responses for API v1 requests unless requesting a binary gallery preview.
        if (! $request->is('api/v1/gallery/*/preview')) {
            $request->headers->set('Accept', 'application/json');
        }

        $plainKey = $this->extractPlainKey($request);
        if ($plainKey === '') {
            return response()->json([
                'ok' => false,
                'error' => 'api_key_required',
                'message' => 'API Key wajib disertakan melalui header Authorization: Bearer <key> atau X-API-Key.',
            ], 401);
        }

        $apiKey = UserApiKey::authenticatePlainKey($plainKey);
        if (! $apiKey || ! $apiKey->user) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid_api_key',
                'message' => 'API Key tidak valid, dinonaktifkan, atau sudah kedaluwarsa.',
            ], 401);
        }

        $user = $apiKey->user;

        if ($requiredScope !== null && $requiredScope !== '' && ! $apiKey->allowsScope($requiredScope)) {
            return response()->json([
                'ok' => false,
                'error' => 'insufficient_scope',
                'required_scope' => $requiredScope,
                'message' => "API Key \"{$apiKey->name}\" tidak memiliki izin untuk scope \"{$requiredScope}\".",
            ], 403);
        }

        if ($requiredScope === 'admin' && ! $user->isAdmin()) {
            return response()->json([
                'ok' => false,
                'error' => 'admin_required',
                'message' => 'Endpoint ini hanya dapat diakses oleh API Key milik user Admin.',
            ], 403);
        }

        $requestedWorkspace = $this->resolveRequestedWorkspaceId($request, $apiKey);
        if ($requestedWorkspace !== '' && Schema::hasTable('workspaces') && ! $user->canAccessWorkspaceId($requestedWorkspace)) {
            return response()->json([
                'ok' => false,
                'error' => 'workspace_forbidden',
                'workspace_id' => $requestedWorkspace,
                'message' => 'Anda tidak memiliki hak akses ke workspace yang diminta.',
            ], 403);
        }

        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        $request->attributes->set('api_key_record', $apiKey);
        $request->attributes->set('api_workspace_id', $requestedWorkspace);

        // Provide an isolated in-memory session store so controllers calling $request->session()
        // run cleanly without persisting cookies or requiring CSRF tokens.
        if (! $request->hasSession()) {
            $session = app('session')->driver('array');
            $session->start();
            if ($requestedWorkspace !== '') {
                $session->put('tebar_profile_id', $requestedWorkspace);
            }
            $request->setLaravelSession($session);
        }

        $apiKey->touchUsage($request->ip());

        return $next($request);
    }

    private function extractPlainKey(Request $request): string
    {
        $bearer = trim((string) $request->bearerToken());
        if ($bearer !== '') {
            return $bearer;
        }

        $headerKey = trim((string) $request->header('X-API-Key', ''));
        if ($headerKey !== '') {
            return $headerKey;
        }

        $queryKey = $request->query('api_key');

        return is_string($queryKey) ? trim($queryKey) : '';
    }

    private function resolveRequestedWorkspaceId(Request $request, UserApiKey $apiKey): string
    {
        $headerWs = trim((string) $request->header('X-Workspace-Id', ''));
        if ($headerWs !== '') {
            return $headerWs;
        }

        $inputWs = $request->input('workspace_id');
        if (is_scalar($inputWs) && trim((string) $inputWs) !== '') {
            return trim((string) $inputWs);
        }

        return trim((string) ($apiKey->default_workspace_id ?? ''));
    }
}
