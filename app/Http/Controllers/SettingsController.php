<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Models\Setting;
use App\Services\BulkAiService;
use App\Services\GowaService;
use App\Services\MediaRetentionService;
use App\Services\TebarAccountService;
use App\Services\TebarApiClient;
use App\Services\TelegramStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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
        private readonly GowaService $gowaService,
    ) {}

    /**
     * Render dedicated /settings page for Tebar API, AI Providers, and Hybrid Telegram Storage.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $uid = $user ? (int) $user->id : null;

        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $overrideKey = is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null;
        $overrideProfile = is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null;

        $payload = $this->accountService->listAccounts($overrideKey, $overrideProfile, false);
        $tebarCreds = $this->apiClient->resolveCredentials(null, '', $uid);
        $aiCfg = $this->bulkAiService->resolveConfig((array) $request->session()->get('tebar_bulk_ai', []), $uid);
        $tgCfg = $this->telegramStorage->resolveConfig($uid);

        $localUnsyncedCount = 0;
        $telegramCount = 0;
        $scheduledDeleteCount = 0;
        $expiredDeleteCount = 0;
        if (Schema::hasTable('media_assets')) {
            $this->retentionService->pruneExpiredThrottled();
            $baseMedia = MediaAsset::query();
            if ($uid !== null && Schema::hasColumn('media_assets', 'user_id') && (! $user || ! $user->isAdmin())) {
                $ownedWsIds = Schema::hasTable('workspaces')
                    ? \App\Models\Workspace::query()->where('owner_id', $uid)->pluck('id')->map(fn ($id) => (string) $id)->all()
                    : [];
                $baseMedia->where(function ($q) use ($uid, $ownedWsIds) {
                    $q->where('user_id', $uid);
                    if ($ownedWsIds !== []) {
                        $q->orWhereIn('workspace_id', $ownedWsIds);
                    }
                });
            }
            $telegramCount = (clone $baseMedia)->whereNotNull('telegram_file_id')->where('telegram_file_id', '!=', '')->count();
            $localUnsyncedCount = (clone $baseMedia)->where(function ($q) {
                $q->whereNull('telegram_file_id')->orWhere('telegram_file_id', '');
            })->count();
            if (Schema::hasColumn('media_assets', 'delete_after_at')) {
                $scheduledDeleteCount = (clone $baseMedia)->whereNotNull('delete_after_at')->count();
                $expiredDeleteCount = (clone $baseMedia)->whereNotNull('delete_after_at')->where('delete_after_at', '<=', now())->count();
            }
        }
        $autoDeletePolicy = $this->retentionService->resolveDefaultPolicy($uid);

        $catalog = $aiCfg['catalog'] ?? $this->bulkAiService->fullCatalog($uid);
        $providerPresets = $this->buildFrontendPresets($catalog, $aiCfg);

        $activeProvider = (string) ($aiCfg['provider'] ?? 'openai');
        $activePreset = $aiCfg['active'] ?? $aiCfg['openai'];
        $hasActiveAiKey = $activeProvider === 'cloudflare'
            ? ($aiCfg['cloudflare']['api_token'] !== '' && $aiCfg['cloudflare']['account_id'] !== '')
            : (($activePreset['api_key'] ?? '') !== '' || ! ($activePreset['requires_api_key'] ?? true));

        return view('settings', [
            'payload' => $payload,
            'activeNav' => 'settings',
            'providerCatalog' => $catalog,
            'providerPresets' => $providerPresets,
            'tebarSettings' => [
                'base_url' => $this->apiClient->baseUrl($uid),
                'profile_id' => (string) (Setting::getValue('tebar.profile_id', '', $uid) ?? ''),
                'has_api_key' => $tebarCreds['api_key'] !== '',
                'masked_key' => $this->maskSecret($tebarCreds['api_key']),
            ],
            'aiSettings' => [
                'provider' => $activeProvider,
                'provider_label' => (string) ($activePreset['label'] ?? BulkAiService::providerLabel($activeProvider, $uid)),
                'has_active_key' => $hasActiveAiKey,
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
                'telegram_count' => $telegramCount,
                'local_unsynced_count' => $localUnsyncedCount,
                'auto_delete_policy' => $autoDeletePolicy,
                'auto_delete_options' => MediaRetentionService::options(),
                'scheduled_delete_count' => $scheduledDeleteCount,
                'expired_delete_count' => $expiredDeleteCount,
            ],
        ]);
    }

    /**
     * Save Tebar API, AI Provider, and Hybrid Telegram Storage settings into `settings` table.
     */
    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $uid = $request->user() ? (int) $request->user()->id : null;
        $catalog = $this->bulkAiService->fullCatalog($uid);
        $validProviders = array_keys($catalog);

        $validated = $request->validate([
            'tebar_base_url' => ['nullable', 'url', 'max:255'],
            'tebar_api_key' => ['nullable', 'string', 'max:255'],
            'tebar_profile_id' => ['nullable', 'string', 'max:120'],
            'clear_tebar_key' => ['nullable', 'boolean'],
            'ai_provider' => ['required', Rule::in($validProviders)],
            'ai_base_url' => ['nullable', 'url', 'max:255'],
            'ai_api_key' => ['nullable', 'string', 'max:300'],
            'clear_ai_key' => ['nullable', 'boolean'],
            'ai_text_model' => ['nullable', 'string', 'max:150'],
            'ai_image_model' => ['nullable', 'string', 'max:150'],
            'ai_image_endpoint' => ['nullable', 'in:auto,edits,generations'],
            'openai_base_url' => ['nullable', 'url', 'max:255'],
            'openai_api_key' => ['nullable', 'string', 'max:300'],
            'clear_openai_key' => ['nullable', 'boolean'],
            'openai_text_model' => ['nullable', 'string', 'max:150'],
            'openai_image_model' => ['nullable', 'string', 'max:150'],
            'cloudflare_account_id' => ['nullable', 'string', 'max:120'],
            'cloudflare_api_token' => ['nullable', 'string', 'max:300'],
            'clear_cloudflare_token' => ['nullable', 'boolean'],
            'cloudflare_text_model' => ['nullable', 'string', 'max:150'],
            'cloudflare_image_model' => ['nullable', 'string', 'max:150'],
            'storage_driver' => ['nullable', 'in:local,telegram,telegram_hybrid'],
            'storage_auto_delete_policy' => ['nullable', Rule::in(array_keys(MediaRetentionService::options()))],
            'telegram_bot_token' => ['nullable', 'string', 'max:255'],
            'telegram_chat_id' => ['nullable', 'string', 'max:120'],
            'clear_telegram_token' => ['nullable', 'boolean'],
            'sso_tab_present' => ['nullable', 'boolean'],
            'sso_enabled' => ['nullable', 'boolean'],
            'sso_url' => ['nullable', 'url', 'max:255'],
            'sso_app_uuid' => ['nullable', 'string', 'max:120'],
            'sso_client_secret' => ['nullable', 'string', 'max:255'],
            'clear_sso_secret' => ['nullable', 'boolean'],
            'sso_mode' => ['nullable', 'in:token,oidc'],
        ]);

        $provider = (string) $validated['ai_provider'];
        $meta = $catalog[$provider] ?? BulkAiService::PROVIDER_CATALOG['openai'];

        $pairs = [
            'ai.provider' => $provider,
        ];

        if ($request->exists('tebar_base_url')) {
            $pairs['tebar.base_url'] = trim((string) ($validated['tebar_base_url'] ?? '')) ?: 'https://api.tebar.app/v1';
        } elseif (Setting::getValue('tebar.base_url', null, $uid) === null) {
            $pairs['tebar.base_url'] = 'https://api.tebar.app/v1';
        }

        if ($request->exists('tebar_profile_id')) {
            $pairs['tebar.profile_id'] = trim((string) ($validated['tebar_profile_id'] ?? ''));
            $request->session()->forget('tebar_profile_id');
        }

        if ($request->boolean('clear_tebar_key')) {
            $pairs['tebar.api_key'] = '';
            $request->session()->forget('tebar_api_key');
        } elseif (trim((string) ($validated['tebar_api_key'] ?? '')) !== '') {
            $pairs['tebar.api_key'] = trim((string) $validated['tebar_api_key']);
            $request->session()->forget('tebar_api_key');
        }

        if ($provider !== 'cloudflare') {
            $baseUrl = trim((string) ($validated['ai_base_url'] ?? $validated['openai_base_url'] ?? $meta['default_base_url']));
            $textModel = trim((string) ($validated['ai_text_model'] ?? $validated['openai_text_model'] ?? $meta['default_text_model']));
            $imageModel = trim((string) ($validated['ai_image_model'] ?? $validated['openai_image_model'] ?? $meta['default_image_model']));
            $imageEndpoint = trim((string) ($validated['ai_image_endpoint'] ?? $meta['image_endpoint']));
            $apiKeyInput = trim((string) ($validated['ai_api_key'] ?? $validated['openai_api_key'] ?? ''));
            $clearKey = $request->boolean('clear_ai_key') || $request->boolean('clear_openai_key');

            if ($provider === 'openai') {
                $pairs['ai.openai.base_url'] = $baseUrl ?: 'https://api.openai.com/v1';
                $pairs['ai.openai.text_model'] = $textModel ?: 'gpt-4o-mini';
                $pairs['ai.openai.image_model'] = $imageModel ?: 'gpt-image-1';
                $pairs['ai.openai.image_endpoint'] = $imageEndpoint ?: 'auto';
                if ($clearKey) {
                    $pairs['ai.openai.api_key'] = '';
                } elseif ($apiKeyInput !== '') {
                    $pairs['ai.openai.api_key'] = $apiKeyInput;
                }
            } else {
                $prefix = "ai.preset.{$provider}";
                $pairs["{$prefix}.base_url"] = $baseUrl ?: $meta['default_base_url'];
                $pairs["{$prefix}.text_model"] = $textModel;
                $pairs["{$prefix}.image_model"] = $imageModel;
                $pairs["{$prefix}.image_endpoint"] = $imageEndpoint ?: $meta['image_endpoint'];
                if ($clearKey) {
                    $pairs["{$prefix}.api_key"] = '';
                } elseif ($apiKeyInput !== '') {
                    $pairs["{$prefix}.api_key"] = $apiKeyInput;
                }
            }
        }

        if ($request->exists('openai_base_url') && $provider !== 'openai') {
            $pairs['ai.openai.base_url'] = trim((string) ($validated['openai_base_url'] ?? 'https://api.openai.com/v1'));
        }
        if ($request->exists('openai_text_model') && $provider !== 'openai') {
            $pairs['ai.openai.text_model'] = trim((string) ($validated['openai_text_model'] ?? 'gpt-4o-mini'));
        }
        if ($request->exists('openai_image_model') && $provider !== 'openai') {
            $pairs['ai.openai.image_model'] = trim((string) ($validated['openai_image_model'] ?? 'gpt-image-1'));
        }
        if ($provider !== 'openai') {
            if ($request->boolean('clear_openai_key')) {
                $pairs['ai.openai.api_key'] = '';
            } elseif (trim((string) ($validated['openai_api_key'] ?? '')) !== '') {
                $pairs['ai.openai.api_key'] = trim((string) $validated['openai_api_key']);
            }
        }

        if ($request->exists('cloudflare_account_id')) {
            $pairs['ai.cloudflare.account_id'] = trim((string) ($validated['cloudflare_account_id'] ?? ''));
        }
        if ($request->exists('cloudflare_text_model')) {
            $pairs['ai.cloudflare.text_model'] = trim((string) ($validated['cloudflare_text_model'] ?? '@cf/meta/llama-3.3-70b-instruct-fp8-fast'));
        }
        if ($request->exists('cloudflare_image_model')) {
            $pairs['ai.cloudflare.image_model'] = trim((string) ($validated['cloudflare_image_model'] ?? '@cf/black-forest-labs/flux-2-klein-9b'));
        }
        if ($request->boolean('clear_cloudflare_token')) {
            $pairs['ai.cloudflare.api_token'] = '';
        } elseif (trim((string) ($validated['cloudflare_api_token'] ?? '')) !== '') {
            $pairs['ai.cloudflare.api_token'] = trim((string) $validated['cloudflare_api_token']);
        }

        $pairs['storage.driver'] = $request->exists('storage_driver')
            ? ($validated['storage_driver'] ?? TelegramStorageService::DRIVER_HYBRID)
            : TelegramStorageService::DRIVER_HYBRID;

        if ($request->exists('storage_auto_delete_policy')) {
            $pairs['storage.auto_delete_policy'] = MediaRetentionService::normalizePolicy(
                $validated['storage_auto_delete_policy'] ?? null
            );
        }

        if ($request->exists('telegram_chat_id')) {
            $pairs['storage.telegram.chat_id'] = trim((string) ($validated['telegram_chat_id'] ?? ''));
        }
        if ($request->boolean('clear_telegram_token')) {
            $pairs['storage.telegram.bot_token'] = '';
        } elseif (trim((string) ($validated['telegram_bot_token'] ?? '')) !== '') {
            $pairs['storage.telegram.bot_token'] = trim((string) $validated['telegram_bot_token']);
        }

        Setting::setMany($pairs, $uid);

        if ($request->user()?->isAdmin() && ($request->boolean('sso_tab_present') || $request->exists('sso_app_uuid') || $request->exists('sso_url'))) {
            $ssoPairs = [
                'sso.url' => rtrim(trim((string) ($validated['sso_url'] ?? '')), '/') ?: 'https://app.damaijaya.my.id',
                'sso.app_uuid' => trim((string) ($validated['sso_app_uuid'] ?? '')),
                'sso.mode' => (string) ($validated['sso_mode'] ?? 'token'),
                'sso.enabled' => $request->boolean('sso_enabled') ? '1' : '0',
            ];
            if ($request->boolean('clear_sso_secret')) {
                $ssoPairs['sso.client_secret'] = '';
            } elseif (trim((string) ($validated['sso_client_secret'] ?? '')) !== '') {
                $ssoPairs['sso.client_secret'] = trim((string) $validated['sso_client_secret']);
            }
            Setting::setMany($ssoPairs, 0);
        }

        $request->session()->forget('tebar_bulk_ai');
        Cache::flush();

        $message = 'Pengaturan API Tebar, Provider AI & Telegram Hybrid tersimpan ke database.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
            ]);
        }

        return redirect()->route('settings.index')->with('toast', $message);
    }

    /**
     * Dynamically create a named Custom AI Provider (e.g. 9Router, Ollama, LiteLLM) for this user.
     */
    public function storeCustomProvider(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'base_url' => ['required', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:300'],
            'text_model' => ['nullable', 'string', 'max:150'],
            'image_model' => ['nullable', 'string', 'max:150'],
            'image_endpoint' => ['nullable', 'in:auto,edits,generations'],
        ]);

        $uid = $request->user() ? (int) $request->user()->id : null;
        $existing = json_decode((string) Setting::getValue('ai.custom_providers', '[]', $uid), true);
        $list = is_array($existing) ? array_values($existing) : [];

        $slug = Str::slug($validated['name'], '_');
        if ($slug === '') {
            $slug = 'endpoint';
        }
        $id = 'custom_'.Str::limit($slug, 32, '').'_'.Str::lower(Str::random(4));
        $baseUrl = rtrim(trim((string) $validated['base_url']), '/');
        $textModel = trim((string) ($validated['text_model'] ?? ''));
        $imageModel = trim((string) ($validated['image_model'] ?? ''));
        $imageEndpoint = trim((string) ($validated['image_endpoint'] ?? 'auto')) ?: 'auto';

        $entry = [
            'id' => $id,
            'name' => trim($validated['name']),
            'base_url' => $baseUrl,
            'text_model' => $textModel,
            'image_model' => $imageModel,
            'image_endpoint' => $imageEndpoint,
        ];
        $list[] = $entry;

        $pairs = [
            'ai.custom_providers' => (string) json_encode($list, JSON_UNESCAPED_UNICODE),
            'ai.provider' => $id,
            "ai.preset.{$id}.base_url" => $baseUrl,
            "ai.preset.{$id}.text_model" => $textModel,
            "ai.preset.{$id}.image_model" => $imageModel,
            "ai.preset.{$id}.image_endpoint" => $imageEndpoint,
        ];
        if (trim((string) ($validated['api_key'] ?? '')) !== '') {
            $pairs["ai.preset.{$id}.api_key"] = trim((string) $validated['api_key']);
        }

        Setting::setMany($pairs, $uid);
        $aiCfg = $this->bulkAiService->resolveConfig([], $uid);
        $catalog = $aiCfg['catalog'] ?? $this->bulkAiService->fullCatalog($uid);
        $presets = $this->buildFrontendPresets($catalog, $aiCfg);

        return response()->json([
            'ok' => true,
            'message' => "Custom provider \"{$entry['name']}\" ditambahkan.",
            'provider_id' => $id,
            'catalog' => $catalog,
            'presets' => $presets,
        ], 201);
    }

    /**
     * Delete one user-created Custom AI Provider (`custom_*`).
     */
    public function destroyCustomProvider(Request $request, string $id): JsonResponse
    {
        $uid = $request->user() ? (int) $request->user()->id : null;
        $existing = json_decode((string) Setting::getValue('ai.custom_providers', '[]', $uid), true);
        $list = is_array($existing) ? $existing : [];

        $found = false;
        $filtered = [];
        foreach ($list as $item) {
            if (is_array($item) && (string) ($item['id'] ?? '') === $id) {
                $found = true;
                continue;
            }
            $filtered[] = $item;
        }

        if (! $found) {
            return response()->json(['ok' => false, 'message' => 'Custom provider tidak ditemukan.'], 404);
        }

        $pairs = [
            'ai.custom_providers' => (string) json_encode(array_values($filtered), JSON_UNESCAPED_UNICODE),
            "ai.preset.{$id}.base_url" => '',
            "ai.preset.{$id}.api_key" => '',
            "ai.preset.{$id}.text_model" => '',
            "ai.preset.{$id}.image_model" => '',
            "ai.preset.{$id}.image_endpoint" => '',
        ];
        if (Setting::getValue('ai.provider', 'openai', $uid) === $id) {
            $pairs['ai.provider'] = 'openai';
        }
        Setting::setMany($pairs, $uid);

        $aiCfg = $this->bulkAiService->resolveConfig([], $uid);
        $catalog = $aiCfg['catalog'] ?? $this->bulkAiService->fullCatalog($uid);
        $presets = $this->buildFrontendPresets($catalog, $aiCfg);

        return response()->json([
            'ok' => true,
            'message' => 'Custom provider berhasil dihapus.',
            'active_provider' => $aiCfg['provider'],
            'catalog' => $catalog,
            'presets' => $presets,
        ]);
    }

    /**
     * Load available models live from the active/typed AI provider (`GET /models` or Cloudflare `ai/models/search`).
     */
    public function fetchAiModels(Request $request): JsonResponse
    {
        $cfg = $this->resolveAiOverrideFromRequest($request);

        try {
            $res = $this->bulkAiService->fetchRemoteModels($cfg);

            return response()->json($res);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Test active or unsaved AI Provider text generation.
     */
    public function testAiText(Request $request): JsonResponse
    {
        $cfg = $this->resolveAiOverrideFromRequest($request);

        try {
            $res = $this->bulkAiService->testTextGeneration($cfg, $request->input('test_text_prompt'));

            return response()->json($res);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Test active or unsaved AI Provider image generation and return base64 preview.
     */
    public function testAiImage(Request $request): JsonResponse
    {
        $cfg = $this->resolveAiOverrideFromRequest($request);

        try {
            $res = $this->bulkAiService->testImageGeneration($cfg, $request->input('test_image_prompt'));

            return response()->json($res);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Test Telegram Bot Token & Private Channel accessibility via Bot API (`getMe` & `getChat`).
     */
    public function testTelegramStorage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bot_token' => ['nullable', 'string', 'max:255'],
            'chat_id' => ['nullable', 'string', 'max:120'],
        ]);

        $uid = $request->user() ? (int) $request->user()->id : null;
        $res = $this->telegramStorage->testConnection(
            $validated['bot_token'] ?? null,
            $validated['chat_id'] ?? null,
            $uid
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Migrate existing local media assets to the configured Telegram Private Channel.
     */
    public function syncTelegramStorage(Request $request): JsonResponse
    {
        $user = $request->user();
        $uid = $user ? (int) $user->id : null;
        $syncOwnerScope = ($user && $user->isAdmin()) ? null : $uid;
        $res = $this->telegramStorage->syncLocalAssets(50, $syncOwnerScope ?? $uid);

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * @param  array<string, array<string, mixed>>  $catalog
     * @param  array<string, mixed>  $aiCfg
     * @return array<string, array<string, mixed>>
     */
    private function buildFrontendPresets(array $catalog, array $aiCfg): array
    {
        $providerPresets = [];
        foreach ($catalog as $pKey => $meta) {
            if ($pKey === 'cloudflare') {
                continue;
            }
            $presetCfg = $aiCfg['presets'][$pKey] ?? $aiCfg['openai'];
            $rawKey = (string) ($presetCfg['api_key'] ?? '');
            $providerPresets[$pKey] = [
                'key' => $pKey,
                'label' => $meta['label'],
                'badge' => $meta['badge'],
                'description' => $meta['description'],
                'base_url' => (string) ($presetCfg['base_url'] ?? $meta['default_base_url']),
                'has_key' => $rawKey !== '',
                'masked_key' => $this->maskSecret($rawKey),
                'text_model' => (string) ($presetCfg['text_model'] ?? $meta['default_text_model']),
                'image_model' => (string) ($presetCfg['image_model'] ?? $meta['default_image_model']),
                'image_endpoint' => (string) ($presetCfg['image_endpoint'] ?? $meta['image_endpoint']),
                'requires_api_key' => (bool) ($meta['requires_api_key'] ?? false),
                'is_custom' => ! empty($meta['is_custom']),
                'text_suggestions' => $meta['text_suggestions'] ?? [],
                'image_suggestions' => $meta['image_suggestions'] ?? [],
            ];
        }

        return $providerPresets;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveAiOverrideFromRequest(Request $request): array
    {
        $uid = $request->user() ? (int) $request->user()->id : null;
        $validProviders = array_keys($this->bulkAiService->fullCatalog($uid));

        $validated = $request->validate([
            'ai_provider' => ['required', Rule::in($validProviders)],
            'ai_base_url' => ['nullable', 'url', 'max:255'],
            'ai_api_key' => ['nullable', 'string', 'max:300'],
            'ai_text_model' => ['nullable', 'string', 'max:150'],
            'ai_image_model' => ['nullable', 'string', 'max:150'],
            'ai_image_endpoint' => ['nullable', 'in:auto,edits,generations'],
            'cloudflare_account_id' => ['nullable', 'string', 'max:120'],
            'cloudflare_api_token' => ['nullable', 'string', 'max:300'],
            'cloudflare_text_model' => ['nullable', 'string', 'max:150'],
            'cloudflare_image_model' => ['nullable', 'string', 'max:150'],
        ]);

        $provider = (string) $validated['ai_provider'];
        $override = ['provider' => $provider];

        if ($provider === 'cloudflare') {
            if (trim((string) ($validated['cloudflare_account_id'] ?? '')) !== '') {
                $override['cloudflare_account_id'] = trim((string) $validated['cloudflare_account_id']);
            }
            if (trim((string) ($validated['cloudflare_api_token'] ?? '')) !== '') {
                $override['cloudflare_api_token'] = trim((string) $validated['cloudflare_api_token']);
            }
            if (trim((string) ($validated['cloudflare_text_model'] ?? '')) !== '') {
                $override['cloudflare_text_model'] = trim((string) $validated['cloudflare_text_model']);
            }
            if (trim((string) ($validated['cloudflare_image_model'] ?? '')) !== '') {
                $override['cloudflare_image_model'] = trim((string) $validated['cloudflare_image_model']);
            }
        } else {
            if (trim((string) ($validated['ai_base_url'] ?? '')) !== '') {
                $url = trim((string) $validated['ai_base_url']);
                $override['base_url'] = $url;
                $override['openai_base_url'] = $url;
            }
            if (trim((string) ($validated['ai_api_key'] ?? '')) !== '') {
                $key = trim((string) $validated['ai_api_key']);
                $override['api_key'] = $key;
                $override['openai_api_key'] = $key;
            }
            if ($request->exists('ai_text_model')) {
                $tm = trim((string) ($validated['ai_text_model'] ?? ''));
                $override['text_model'] = $tm;
                $override['openai_text_model'] = $tm;
            }
            if ($request->exists('ai_image_model')) {
                $im = trim((string) ($validated['ai_image_model'] ?? ''));
                $override['image_model'] = $im;
                $override['openai_image_model'] = $im;
            }
            if (! empty($validated['ai_image_endpoint'])) {
                $override['image_endpoint'] = (string) $validated['ai_image_endpoint'];
            }
        }

        return $this->bulkAiService->resolveConfig($override, $uid);
    }

    /**
     * Dedicated Admin page (/admin/sso) for managing global SSO Damai Jaya integration.
     */
    public function adminSsoIndex(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $payload = $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        $ssoCfg = SsoController::resolveConfig();

        return view('admin.sso', [
            'payload' => $payload,
            'activeNav' => 'admin.sso',
            'ssoSettings' => [
                'enabled' => $ssoCfg['enabled'],
                'url' => $ssoCfg['url'],
                'app_uuid' => $ssoCfg['uuid'],
                'has_client_secret' => $ssoCfg['client_secret'] !== '',
                'masked_client_secret' => $this->maskSecret($ssoCfg['client_secret']),
                'has_api_key' => $ssoCfg['api_key'] !== '',
                'masked_api_key' => $this->maskSecret($ssoCfg['api_key']),
                'mode' => $ssoCfg['mode'],
                'callback_token_url' => route('sso.callback'),
                'callback_oidc_url' => route('sso.oidc.callback'),
            ],
        ]);
    }

    /**
     * Save global SSO Damai Jaya settings from /admin/sso.
     */
    public function adminSsoUpdate(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'sso_enabled' => ['nullable', 'boolean'],
            'sso_url' => ['required', 'url', 'max:255'],
            'sso_app_uuid' => ['nullable', 'string', 'max:120'],
            'sso_client_secret' => ['nullable', 'string', 'max:255'],
            'clear_sso_secret' => ['nullable', 'boolean'],
            'sso_api_key' => ['nullable', 'string', 'max:255'],
            'clear_sso_api_key' => ['nullable', 'boolean'],
            'sso_mode' => ['required', 'in:token,oidc'],
        ]);

        $ssoPairs = [
            'sso.url' => rtrim(trim((string) $validated['sso_url']), '/') ?: 'https://app.damaijaya.my.id',
            'sso.app_uuid' => trim((string) ($validated['sso_app_uuid'] ?? '')),
            'sso.mode' => (string) $validated['sso_mode'],
            'sso.enabled' => $request->boolean('sso_enabled') ? '1' : '0',
        ];

        if ($request->boolean('clear_sso_secret')) {
            $ssoPairs['sso.client_secret'] = '';
        } elseif (trim((string) ($validated['sso_client_secret'] ?? '')) !== '') {
            $ssoPairs['sso.client_secret'] = trim((string) $validated['sso_client_secret']);
        }

        if ($request->boolean('clear_sso_api_key')) {
            $ssoPairs['sso.api_key'] = '';
        } elseif (trim((string) ($validated['sso_api_key'] ?? '')) !== '') {
            $ssoPairs['sso.api_key'] = trim((string) $validated['sso_api_key']);
        }

        Setting::setMany($ssoPairs, 0);
        Cache::flush();

        $message = 'Konfigurasi SSO Damai Jaya berhasil disimpan.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
            ]);
        }

        return redirect()->route('admin.sso.index')->with('toast', $message);
    }

    /**
     * Dedicated Admin page (/admin/whatsapp) for GOWA server auth & live server status.
     */
    public function adminWhatsappIndex(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $payload = $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        $cfg = $this->gowaService->resolveConfig();
        $status = $this->gowaService->checkServerStatus();

        return view('admin.whatsapp', [
            'payload' => $payload,
            'activeNav' => 'admin.whatsapp',
            'waSettings' => [
                'base_url' => $cfg['base_url'],
                'username' => $cfg['username'],
                'has_password' => $cfg['password'] !== '',
                'masked_password' => $this->maskSecret($cfg['password']),
            ],
            'serverStatus' => $status,
        ]);
    }

    /**
     * Save global GOWA server URL & Basic Auth credentials (Admin only).
     */
    public function adminWhatsappUpdate(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'gowa_base_url' => ['required', 'url', 'max:255'],
            'gowa_username' => ['nullable', 'string', 'max:120'],
            'gowa_password' => ['nullable', 'string', 'max:255'],
            'clear_gowa_password' => ['nullable', 'boolean'],
        ]);

        $pairs = [
            'whatsapp.gowa.base_url' => rtrim(trim((string) $validated['gowa_base_url']), '/'),
            'whatsapp.gowa.username' => trim((string) ($validated['gowa_username'] ?? '')),
        ];

        if ($request->boolean('clear_gowa_password')) {
            $pairs['whatsapp.gowa.password'] = '';
        } elseif (trim((string) ($validated['gowa_password'] ?? '')) !== '') {
            $pairs['whatsapp.gowa.password'] = trim((string) $validated['gowa_password']);
        }

        Setting::setMany($pairs, 0);
        Cache::flush();

        $message = 'Konfigurasi server WhatsApp (GOWA) berhasil disimpan.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()->route('admin.whatsapp.index')->with('toast', $message);
    }

    /**
     * Test GOWA server connectivity & auth live from /admin/whatsapp.
     */
    public function testWhatsappServer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'gowa_base_url' => ['nullable', 'url', 'max:255'],
            'gowa_username' => ['nullable', 'string', 'max:120'],
            'gowa_password' => ['nullable', 'string', 'max:255'],
        ]);

        $res = $this->gowaService->checkServerStatus(
            $validated['gowa_base_url'] ?? null,
            $validated['gowa_username'] ?? null,
            $validated['gowa_password'] ?? null
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Test connectivity to the configured app.damaijaya.my.id SSO server (Admin only).
     */
    public function testSsoConnection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sso_url' => ['nullable', 'url', 'max:255'],
        ]);

        $cfg = SsoController::resolveConfig();
        $url = rtrim(trim((string) ($validated['sso_url'] ?? $cfg['url'])), '/') ?: 'https://app.damaijaya.my.id';

        try {
            $discoveryRes = Http::timeout(10)->acceptJson()->get($url.'/oauth/.well-known/openid-configuration');
            if ($discoveryRes->successful() && is_array($discoveryRes->json()) && filled($discoveryRes->json('authorization_endpoint'))) {
                return response()->json([
                    'ok' => true,
                    'message' => "Server SSO {$url} aktif dan mendukung Custom SSO Token & OIDC.",
                    'issuer' => (string) ($discoveryRes->json('issuer') ?? $url),
                ]);
            }

            $fallbackRes = Http::timeout(10)->get($url.'/login');
            if ($fallbackRes->successful()) {
                return response()->json([
                    'ok' => true,
                    'message' => "Server {$url} dapat dijangkau (HTTP {$fallbackRes->status()}).",
                ]);
            }

            return response()->json([
                'ok' => false,
                'message' => "Server SSO {$url} merespons HTTP {$discoveryRes->status()}.",
            ], 422);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => "Gagal menghubungi {$url}: ".$e->getMessage(),
            ], 422);
        }
    }

    /**
     * Trigger immediate deletion of any media assets whose retention deadline has elapsed.
     */
    public function pruneExpiredMedia(Request $request): JsonResponse
    {
        $deleted = $this->retentionService->pruneExpired(200);

        return response()->json([
            'ok' => true,
            'deleted_count' => $deleted,
            'message' => $deleted > 0
                ? "{$deleted} gambar kadaluarsa berhasil dihapus dari storage & galeri."
                : 'Tidak ada gambar yang melewati batas waktu retensi saat ini.',
        ]);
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
}
