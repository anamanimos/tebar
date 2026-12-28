<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\BulkAiService;
use App\Services\MediaRetentionService;
use App\Services\TebarAccountService;
use App\Services\TebarApiClient;
use App\Services\TelegramStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly TebarApiClient $apiClient,
        private readonly BulkAiService $bulkAiService,
        private readonly TelegramStorageService $telegramStorage,
        private readonly MediaRetentionService $retentionService,
    ) {}

    public function index(Request $request): View
    {
        return $this->renderSection($request, 'tebar');
    }

    public function tebar(Request $request): View
    {
        return $this->renderSection($request, 'tebar');
    }

    public function ai(Request $request): View
    {
        return $this->renderSection($request, 'ai');
    }

    public function storage(Request $request): View
    {
        return $this->renderSection($request, 'storage');
    }

    private function renderSection(Request $request, string $section): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;
        $overrideProfile = is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null;

        $payload = $this->accountService->listAccounts($overrideKey, $overrideProfile, false);
        $tebarCreds = $this->apiClient->resolveCredentials($overrideKey, $overrideProfile);
        $aiCfg = $this->bulkAiService->resolveConfig((array) $request->session()->get('tebar_bulk_ai', []));
        $tgCfg = $this->telegramStorage->resolveConfig();
        $retentionPolicy = $this->retentionService->resolveDefaultPolicy(null, $tebarCreds['profile_id'] ?: null);

        return view('settings', [
            'payload' => $payload,
            'activeNav' => 'settings',
            'settingsSection' => $section,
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
            'storageSettings' => [
                'driver' => $tgCfg['driver'],
                'has_bot_token' => $tgCfg['bot_token'] !== '',
                'masked_bot_token' => $this->maskSecret($tgCfg['bot_token']),
                'chat_id' => $tgCfg['chat_id'],
                'retention_policy' => $retentionPolicy,
                'retention_options' => MediaRetentionService::options(),
            ],
        ]);
    }

    /**
     * Save settings per section (tebar, ai, storage) or all fields together.
     */
    public function update(Request $request): RedirectResponse
    {
        $section = (string) $request->input('section', 'all');

        if ($section === 'tebar' || $section === 'all') {
            $validated = $request->validate([
                'tebar_base_url' => ['nullable', 'url', 'max:255'],
                'tebar_api_key' => ['nullable', 'string', 'max:255'],
                'tebar_profile_id' => ['nullable', 'string', 'max:120'],
                'clear_tebar_key' => ['nullable', 'boolean'],
            ]);

            $pairs = [
                'tebar.base_url' => $validated['tebar_base_url'] ?? 'https://api.tebar.app/v1',
                'tebar.profile_id' => $validated['tebar_profile_id'] ?? '',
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
            Setting::setMany($pairs);
        }

        if ($section === 'ai' || $section === 'all') {
            $validated = $request->validate([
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
                'ai.provider' => $validated['ai_provider'],
                'ai.openai.base_url' => $validated['openai_base_url'] ?? 'https://api.openai.com/v1',
                'ai.openai.text_model' => $validated['openai_text_model'] ?? 'gpt-4o-mini',
                'ai.openai.image_model' => $validated['openai_image_model'] ?? 'gpt-image-1',
                'ai.cloudflare.account_id' => $validated['cloudflare_account_id'] ?? '',
                'ai.cloudflare.text_model' => $validated['cloudflare_text_model'] ?? '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
                'ai.cloudflare.image_model' => $validated['cloudflare_image_model'] ?? '@cf/runwayml/stable-diffusion-v1-5-img2img',
            ];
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
            $request->session()->forget('tebar_bulk_ai');
        }

        if ($section === 'storage') {
            $validated = $request->validate([
                'storage_driver' => ['required', Rule::in([
                    TelegramStorageService::DRIVER_LOCAL,
                    TelegramStorageService::DRIVER_TELEGRAM,
                    TelegramStorageService::DRIVER_HYBRID,
                ])],
                'telegram_bot_token' => ['nullable', 'string', 'max:300'],
                'clear_telegram_bot_token' => ['nullable', 'boolean'],
                'telegram_chat_id' => ['nullable', 'string', 'max:120'],
                'auto_delete_policy' => ['required', Rule::in(array_keys(MediaRetentionService::options()))],
            ]);

            $pairs = [
                'storage.driver' => $validated['storage_driver'],
                'storage.telegram.chat_id' => trim((string) ($validated['telegram_chat_id'] ?? '')),
                'storage.auto_delete_policy' => $validated['auto_delete_policy'],
            ];
            if ($request->boolean('clear_telegram_bot_token')) {
                $pairs['storage.telegram.bot_token'] = '';
            } elseif (trim((string) ($validated['telegram_bot_token'] ?? '')) !== '') {
                $pairs['storage.telegram.bot_token'] = trim((string) $validated['telegram_bot_token']);
            }
            Setting::setMany($pairs);
        }

        Cache::flush();

        $redirectRoute = match ($section) {
            'ai' => 'settings.ai',
            'storage' => 'settings.storage',
            'tebar' => 'settings.tebar',
            default => 'settings.index',
        };

        return redirect()->route($redirectRoute)->with('toast', 'Pengaturan berhasil disimpan ke database.');
    }

    /**
     * Test live AI API connection with either form inputs or stored credentials.
     */
    public function testAiText(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ai_provider' => ['required', 'in:openai,cloudflare'],
            'openai_base_url' => ['nullable', 'url', 'max:255'],
            'openai_api_key' => ['nullable', 'string', 'max:300'],
            'openai_text_model' => ['nullable', 'string', 'max:120'],
            'cloudflare_account_id' => ['nullable', 'string', 'max:120'],
            'cloudflare_api_token' => ['nullable', 'string', 'max:300'],
            'cloudflare_text_model' => ['nullable', 'string', 'max:150'],
            'prompt' => ['nullable', 'string', 'max:500'],
        ]);

        $provider = $validated['ai_provider'];
        $stored = $this->bulkAiService->resolveConfig();
        $prompt = trim((string) ($validated['prompt'] ?? '')) ?: 'Balas singkat maksimal 1 kalimat: Koneksi AI TEBAR berhasil terhubung.';
        $startedAt = microtime(true);

        try {
            if ($provider === 'cloudflare') {
                $accountId = trim((string) ($validated['cloudflare_account_id'] ?? '')) ?: $stored['cloudflare']['account_id'];
                $apiToken = trim((string) ($validated['cloudflare_api_token'] ?? '')) ?: $stored['cloudflare']['api_token'];
                $model = ltrim(trim((string) ($validated['cloudflare_text_model'] ?? '')) ?: $stored['cloudflare']['text_model'], '/');

                if ($accountId === '' || $apiToken === '') {
                    return response()->json(['ok' => false, 'message' => 'Cloudflare Account ID dan API Token wajib diisi.'], 422);
                }

                $url = sprintf('https://api.cloudflare.com/client/v4/accounts/%s/ai/run/%s', urlencode($accountId), $model);
                $res = Http::withHeaders([
                    'Authorization' => 'Bearer '.$apiToken,
                    'Content-Type' => 'application/json',
                ])->timeout(25)->post($url, [
                    'messages' => [
                        ['role' => 'system', 'content' => 'Jawab ringkas dalam Bahasa Indonesia.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);

                if (! $res->successful()) {
                    $err = (string) ($res->json('errors.0.message') ?: 'HTTP '.$res->status());

                    return response()->json(['ok' => false, 'message' => 'Gagal Cloudflare AI: '.$err], 502);
                }

                $reply = trim((string) ($res->json('result.response') ?? $res->json('result.choices.0.message.content') ?? ''));
            } else {
                $baseUrl = rtrim(trim((string) ($validated['openai_base_url'] ?? '')) ?: $stored['openai']['base_url'], '/');
                $apiKey = trim((string) ($validated['openai_api_key'] ?? '')) ?: $stored['openai']['api_key'];
                $model = trim((string) ($validated['openai_text_model'] ?? '')) ?: $stored['openai']['text_model'];

                if ($apiKey === '') {
                    return response()->json(['ok' => false, 'message' => 'API Key OpenAI-compatible wajib diisi terlebih dahulu.'], 422);
                }

                $res = Http::withHeaders([
                    'Authorization' => 'Bearer '.$apiKey,
                    'Content-Type' => 'application/json',
                ])->timeout(25)->post($baseUrl.'/chat/completions', [
                    'model' => $model ?: 'gpt-4o-mini',
                    'messages' => [
                        ['role' => 'system', 'content' => 'Jawab ringkas dalam Bahasa Indonesia.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.4,
                ]);

                if (! $res->successful()) {
                    $err = (string) ($res->json('error.message') ?: 'HTTP '.$res->status());

                    return response()->json(['ok' => false, 'message' => 'Gagal OpenAI API: '.$err], 502);
                }

                $reply = trim((string) ($res->json('choices.0.message.content') ?? ''));
            }

            $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

            return response()->json([
                'ok' => true,
                'provider' => $provider,
                'model' => $model,
                'reply' => $reply !== '' ? $reply : '(Respon kosong dari model)',
                'elapsed_ms' => $elapsedMs,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Error koneksi AI: '.$e->getMessage(),
            ], 502);
        }
    }

    public function testTelegramStorage(Request $request): JsonResponse
    {
        $cfg = $this->telegramStorage->resolveConfig();
        $botToken = trim((string) $request->input('telegram_bot_token', '')) ?: $cfg['bot_token'];
        $chatId = trim((string) $request->input('telegram_chat_id', '')) ?: $cfg['chat_id'];

        if ($botToken === '' || $chatId === '') {
            return response()->json(['ok' => false, 'message' => 'Bot Token dan Chat ID Telegram wajib diisi.'], 422);
        }

        try {
            $res = Http::timeout(12)->get('https://api.telegram.org/bot'.$botToken.'/getChat', [
                'chat_id' => $chatId,
            ]);
            if (! $res->successful() || ! ($res->json('ok') ?? false)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Gagal verifikasi Telegram: '.($res->json('description') ?: 'HTTP '.$res->status()),
                ], 502);
            }

            return response()->json([
                'ok' => true,
                'message' => 'Telegram terhubung ke chat: '.($res->json('result.title') ?? $res->json('result.username') ?? $chatId),
            ]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Error Telegram: '.$e->getMessage()], 502);
        }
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
            'waSettings' => [
                'base_url' => $cfg['base_url'],
                'username' => $cfg['username'],
                'has_password' => $cfg['password'] !== '',
                'masked_password' => $this->maskSecret($cfg['password']),
            ],
            'serverStatus' => $serverStatus,
        ]);
    }

    public function saveAdminWhatsapp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'gowa_base_url' => ['required', 'url'],
            'gowa_username' => ['nullable', 'string', 'max:120'],
            'gowa_password' => ['nullable', 'string', 'max:255'],
            'clear_gowa_password' => ['nullable', 'boolean'],
        ]);

        $pairs = [
            'whatsapp.gowa.base_url' => rtrim($validated['gowa_base_url'], '/'),
            'whatsapp.gowa.username' => trim((string) ($validated['gowa_username'] ?? '')),
        ];
        if ($request->boolean('clear_gowa_password')) {
            $pairs['whatsapp.gowa.password'] = '';
        } elseif (isset($validated['gowa_password']) && trim((string) $validated['gowa_password']) !== '') {
            $pairs['whatsapp.gowa.password'] = trim((string) $validated['gowa_password']);
        }
        Setting::setMany($pairs, 0);

        return back()->with('status', 'Konfigurasi WhatsApp (GOWA) berhasil disimpan.');
    }

    public function testAdminWhatsapp(): JsonResponse
    {
        $status = app(\App\Services\GowaService::class)->checkServerStatus();

        return response()->json($status, ($status['ok'] ?? false) ? 200 : 502);
    }

    public function adminInstagram(): View
    {
        $aiograpi = app(\App\Services\AiograpiService::class);
        $cfg = $aiograpi->resolveConfig();
        $serverStatus = $aiograpi->checkServerStatus();

        return view('admin.instagram', [
            'activeNav' => 'admin.instagram',
            'payload' => ['source' => 'local'],
            'igSettings' => [
                'base_url' => $cfg['base_url'],
                'has_api_key' => $cfg['api_key'] !== '',
                'masked_api_key' => $this->maskSecret($cfg['api_key']),
            ],
            'serverStatus' => $serverStatus,
        ]);
    }

    public function saveAdminInstagram(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'aiograpi_base_url' => ['required', 'url'],
            'aiograpi_api_key' => ['nullable', 'string', 'max:255'],
            'clear_aiograpi_api_key' => ['nullable', 'boolean'],
        ]);

        $pairs = [
            'instagram.aiograpi.base_url' => rtrim($validated['aiograpi_base_url'], '/'),
        ];
        if ($request->boolean('clear_aiograpi_api_key')) {
            $pairs['instagram.aiograpi.api_key'] = '';
        } elseif (isset($validated['aiograpi_api_key']) && trim((string) $validated['aiograpi_api_key']) !== '') {
            $pairs['instagram.aiograpi.api_key'] = trim((string) $validated['aiograpi_api_key']);
        }

        Setting::setMany($pairs, 0);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Konfigurasi Instagram (Aiograpi) berhasil disimpan.']);
        }

        return back()->with('status', 'Konfigurasi Instagram (Aiograpi) berhasil disimpan.');
    }

    public function testAdminInstagram(Request $request): JsonResponse
    {
        $baseUrl = trim((string) $request->input('aiograpi_base_url', ''));
        $apiKey = trim((string) $request->input('aiograpi_api_key', ''));
        $status = app(\App\Services\AiograpiService::class)->checkServerStatus(
            $baseUrl !== '' ? $baseUrl : null,
            $apiKey !== '' ? $apiKey : null
        );

        return response()->json($status, ($status['ok'] ?? false) ? 200 : 502);
    }
}
