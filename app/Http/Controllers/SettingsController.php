<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\BulkAiService;
use App\Services\TebarAccountService;
use App\Services\TebarApiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly TebarApiClient $apiClient,
        private readonly BulkAiService $bulkAiService,
    ) {}

    /**
     * Render dedicated /settings page for Tebar API & AI Provider configuration (stored in settings table).
     */
    public function index(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;
        $overrideProfile = is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null;

        $payload = $this->accountService->listAccounts($overrideKey, $overrideProfile, false);
        $tebarCreds = $this->apiClient->resolveCredentials($overrideKey, $overrideProfile);
        $aiCfg = $this->bulkAiService->resolveConfig((array) $request->session()->get('tebar_bulk_ai', []));

        return view('settings', [
            'payload' => $payload,
            'activeNav' => 'settings',
            'tebarSettings' => [
                'base_url' => $this->apiClient->baseUrl(),
                'profile_id' => $tebarCreds['profile_id'],
                'has_api_key' => $tebarCreds['api_key'] !== '',
                'masked_key' => $this->maskSecret($tebarCreds['api_key']),
            ],
            'aiSettings' => [
                'provider' => $aiCfg['provider'],
                'openai_base_url' => $aiCfg['openai']['base_url'],
                'has_openai_key' => $aiCfg['openai']['api_key'] !== '',
                'masked_openai_key' => $this->maskSecret($aiCfg['openai']['api_key']),
                'openai_text_model' => $aiCfg['openai']['text_model'],
                'openai_image_model' => $aiCfg['openai']['image_model'],
                'cloudflare_account_id' => $aiCfg['cloudflare']['account_id'],
                'has_cloudflare_token' => $aiCfg['cloudflare']['api_token'] !== '',
                'masked_cloudflare_token' => $this->maskSecret($aiCfg['cloudflare']['api_token']),
                'cloudflare_text_model' => $aiCfg['cloudflare']['text_model'],
                'cloudflare_image_model' => $aiCfg['cloudflare']['image_model'],
            ],
        ]);
    }

    /**
     * Save Tebar API and AI Provider settings as key-value pairs in the `settings` table.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tebar_base_url' => ['nullable', 'url', 'max:255'],
            'tebar_api_key' => ['nullable', 'string', 'max:255'],
            'tebar_profile_id' => ['nullable', 'string', 'max:120'],
            'clear_tebar_key' => ['nullable', 'boolean'],
            'ai_provider' => ['required', 'in:openai,cloudflare'],
            'openai_base_url' => ['nullable', 'url', 'max:255'],
            'openai_api_key' => ['nullable', 'string', 'max:300'],
            'clear_openai_key' => ['nullable', 'boolean'],
            'openai_text_model' => ['nullable', 'string', 'max:120'],
            'openai_image_model' => ['nullable', 'string', 'max:120'],
            'cloudflare_account_id' => ['nullable', 'string', 'max:120'],
            'cloudflare_api_token' => ['nullable', 'string', 'max:300'],
            'clear_cloudflare_token' => ['nullable', 'boolean'],
            'cloudflare_text_model' => ['nullable', 'string', 'max:150'],
            'cloudflare_image_model' => ['nullable', 'string', 'max:150'],
        ]);

        $pairs = [
            'tebar.base_url' => $validated['tebar_base_url'] ?? 'https://api.tebar.app/v1',
            'tebar.profile_id' => $validated['tebar_profile_id'] ?? '',
            'ai.provider' => $validated['ai_provider'],
            'ai.openai.base_url' => $validated['openai_base_url'] ?? 'https://api.openai.com/v1',
            'ai.openai.text_model' => $validated['openai_text_model'] ?? 'gpt-4o-mini',
            'ai.openai.image_model' => $validated['openai_image_model'] ?? 'gpt-image-1',
            'ai.cloudflare.account_id' => $validated['cloudflare_account_id'] ?? '',
            'ai.cloudflare.text_model' => $validated['cloudflare_text_model'] ?? '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
            'ai.cloudflare.image_model' => $validated['cloudflare_image_model'] ?? '@cf/runwayml/stable-diffusion-v1-5-img2img',
        ];

        if ($request->boolean('clear_tebar_key')) {
            $pairs['tebar.api_key'] = '';
            $request->session()->forget('tebar_api_key');
        } elseif (trim((string) ($validated['tebar_api_key'] ?? '')) !== '') {
            $pairs['tebar.api_key'] = trim((string) $validated['tebar_api_key']);
            $request->session()->forget('tebar_api_key');
        }

        if (trim((string) ($validated['tebar_profile_id'] ?? '')) !== '' || $request->has('tebar_profile_id')) {
            $request->session()->forget('tebar_profile_id');
        }

        if ($request->boolean('clear_openai_key')) {
            $pairs['ai.openai.api_key'] = '';
        } elseif (trim((string) ($validated['openai_api_key'] ?? '')) !== '') {
            $pairs['ai.openai.api_key'] = trim((string) $validated['openai_api_key']);
        }

        if ($request->boolean('clear_cloudflare_token')) {
            $pairs['ai.cloudflare.api_token'] = '';
        } elseif (trim((string) ($validated['cloudflare_api_token'] ?? '')) !== '') {
            $pairs['ai.cloudflare.api_token'] = trim((string) $validated['cloudflare_api_token']);
        }

        Setting::setMany($pairs);

        // Clear any leftover session AI overrides so DB settings act as single source of truth
        $request->session()->forget('tebar_bulk_ai');
        Cache::flush();

        return redirect()->route('settings.index')->with('toast', 'Pengaturan API Tebar & Provider AI tersimpan ke database.');
    }

    private function maskSecret(string $secret): string
    {
        $clean = trim($secret);
        if ($clean === '') {
            return '';
        }
        $len = strlen($clean);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }

        return substr($clean, 0, 5).'••••••'.substr($clean, -4);
    }

    public function adminWhatsapp(): View
    {
        $gowaService = app(\App\Services\GowaService::class);
        $cfg = $gowaService->resolveConfig();
        $serverStatus = $gowaService->checkServerStatus();

        return view('admin.whatsapp', [
            'activeNav' => 'admin.whatsapp',
            'payload' => ['source' => 'local'],
            'gowaConfig' => $cfg,
            'serverStatus' => $serverStatus,
        ]);
    }

    public function saveAdminWhatsapp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'gowa_base_url' => ['required', 'url'],
            'gowa_username' => ['nullable', 'string', 'max:120'],
            'gowa_password' => ['nullable', 'string', 'max:255'],
        ]);

        $pairs = [
            'gowa.base_url' => rtrim($validated['gowa_base_url'], '/'),
            'gowa.username' => trim((string) ($validated['gowa_username'] ?? '')),
        ];
        if (isset($validated['gowa_password']) && trim((string) $validated['gowa_password']) !== '') {
            $pairs['gowa.password'] = trim((string) $validated['gowa_password']);
        }
        Setting::setMany($pairs);

        return back()->with('status', 'Konfigurasi WhatsApp (GOWA) berhasil disimpan.');
    }

    public function testAdminWhatsapp(): \Illuminate\Http\JsonResponse
    {
        $status = app(\App\Services\GowaService::class)->checkServerStatus();

        return response()->json($status, ($status['ok'] ?? false) ? 200 : 502);
    }
}
