<?php

namespace App\Http\Controllers;

use App\Models\AiProvider;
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

        $aiProviders = $this->bulkAiService->listProviders()->map(fn (AiProvider $p) => $this->serializeAiProvider($p))->values()->all();

        return view('settings', [
            'payload' => $payload,
            'activeNav' => 'settings',
            'settingsSection' => $section,
            'aiProviders' => $aiProviders,
            'aiPresets' => AiProvider::presets(),
            'aiRoleRoutes' => $this->bulkAiService->getRoleRoutes(),
            'aiRoleStatuses' => $this->bulkAiService->getRoleStatuses(),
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
            $this->bulkAiService->syncLegacySaveToProviders($pairs);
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
     * Store a new custom/preset AI provider with full protocol & model specs.
     */
    public function storeAiProvider(Request $request): JsonResponse
    {
        if (! AiProvider::tableReady()) {
            return response()->json(['ok' => false, 'message' => 'Tabel ai_providers belum dimigrasi.'], 422);
        }

        $data = $this->validateAiProviderPayload($request, false);
        $uid = auth()->check() ? (int) auth()->id() : null;

        if (! empty($data['is_default'])) {
            AiProvider::query()->forOwner($uid)->update(['is_default' => false]);
            $data['is_active'] = true;
        } elseif (! AiProvider::query()->forOwner($uid)->exists()) {
            $data['is_default'] = true;
            $data['is_active'] = true;
        }

        $provider = AiProvider::query()->create($data + ['user_id' => $uid]);
        if ($provider->is_default) {
            $this->syncProviderToLegacySettings($provider);
        }
        Cache::flush();

        return response()->json([
            'ok' => true,
            'provider' => $this->serializeAiProvider($provider),
            'message' => "Provider AI \"{$provider->name}\" berhasil ditambahkan.",
        ], 201);
    }

    /**
     * Update an existing AI provider's specs and credentials.
     */
    public function updateAiProvider(Request $request, AiProvider $aiProvider): JsonResponse
    {
        if (! $this->canAccessAiProvider($request, $aiProvider)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan mengubah provider ini.'], 403);
        }

        $data = $this->validateAiProviderPayload($request, true);
        if ($request->boolean('clear_api_key')) {
            $data['api_key'] = '';
        } elseif (array_key_exists('api_key', $data) && trim((string) $data['api_key']) === '') {
            unset($data['api_key']);
        }

        $uid = auth()->check() ? (int) auth()->id() : null;
        if (! empty($data['is_default'])) {
            AiProvider::query()->forOwner($uid)->where('id', '!=', $aiProvider->id)->update(['is_default' => false]);
            $data['is_active'] = true;
        }

        $aiProvider->update($data);
        $aiProvider->refresh();

        if ($aiProvider->is_default) {
            $this->syncProviderToLegacySettings($aiProvider);
        }
        Cache::flush();

        return response()->json([
            'ok' => true,
            'provider' => $this->serializeAiProvider($aiProvider),
            'message' => "Provider AI \"{$aiProvider->name}\" berhasil diperbarui.",
        ]);
    }

    /**
     * Mark one saved AI provider as primary default.
     */
    public function setDefaultAiProvider(Request $request, AiProvider $aiProvider): JsonResponse
    {
        if (! $this->canAccessAiProvider($request, $aiProvider)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $uid = auth()->check() ? (int) auth()->id() : null;
        AiProvider::query()->forOwner($uid)->where('id', '!=', $aiProvider->id)->update(['is_default' => false]);
        $aiProvider->update(['is_default' => true, 'is_active' => true]);
        $this->syncProviderToLegacySettings($aiProvider->fresh());
        Cache::flush();

        return response()->json(['ok' => true, 'provider' => $this->serializeAiProvider($aiProvider->fresh())]);
    }

    /**
     * Toggle active status of a saved AI provider.
     */
    public function toggleAiProvider(Request $request, AiProvider $aiProvider): JsonResponse
    {
        if (! $this->canAccessAiProvider($request, $aiProvider)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $nextActive = ! $aiProvider->is_active;
        $aiProvider->update([
            'is_active' => $nextActive,
            'is_default' => $nextActive ? $aiProvider->is_default : false,
        ]);

        if (! $nextActive && $aiProvider->is_default === false) {
            $uid = auth()->check() ? (int) auth()->id() : null;
            if (! AiProvider::query()->forOwner($uid)->where('is_default', true)->exists()) {
                $replacement = AiProvider::query()->forOwner($uid)->where('is_active', true)->orderBy('priority')->orderBy('id')->first();
                if ($replacement) {
                    $replacement->update(['is_default' => true]);
                    $this->syncProviderToLegacySettings($replacement);
                }
            }
        }
        Cache::flush();

        return response()->json(['ok' => true, 'provider' => $this->serializeAiProvider($aiProvider->fresh())]);
    }

    /**
     * Delete a saved AI provider.
     */
    public function destroyAiProvider(Request $request, AiProvider $aiProvider): JsonResponse
    {
        if (! $this->canAccessAiProvider($request, $aiProvider)) {
            return response()->json(['ok' => false, 'message' => 'Tidak diizinkan.'], 403);
        }

        $wasDefault = (bool) $aiProvider->is_default;
        $uid = auth()->check() ? (int) auth()->id() : null;
        $aiProvider->delete();

        if ($wasDefault) {
            $replacement = AiProvider::query()->forOwner($uid)->where('is_active', true)->orderBy('priority')->orderBy('id')->first();
            if ($replacement) {
                $replacement->update(['is_default' => true]);
                $this->syncProviderToLegacySettings($replacement);
            }
        }
        Cache::flush();

        return response()->json(['ok' => true]);
    }

    /**
     * Save per-role AI provider switcher status & ordered failover routing (like /aremastyle).
     */
    public function saveAiRoleRoutes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'array'],
            'enabled.agent' => ['required', 'boolean'],
            'enabled.text' => ['required', 'boolean'],
            'enabled.image' => ['required', 'boolean'],
            'routes' => ['required', 'array'],
            'routes.agent' => ['nullable', 'array'],
            'routes.text' => ['nullable', 'array'],
            'routes.image' => ['nullable', 'array'],
        ]);

        $uid = auth()->check() ? (int) auth()->id() : null;
        $validIds = AiProvider::tableReady()
            ? AiProvider::query()->forOwner($uid)->pluck('id')->map(fn ($v) => (int) $v)->all()
            : [];
        $validSet = array_flip($validIds);

        $cleanRoutes = [];
        foreach (['agent', 'text', 'image'] as $role) {
            $cleanRoutes[$role] = [];
            $seen = [];
            foreach ((array) ($validated['routes'][$role] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $pid = isset($item['provider_id']) ? (int) $item['provider_id'] : 0;
                if ($pid <= 0 || isset($seen[$pid]) || ! isset($validSet[$pid])) {
                    continue;
                }
                $seen[$pid] = true;
                $cleanRoutes[$role][] = [
                    'provider_id' => $pid,
                    'model' => trim((string) ($item['model'] ?? '')),
                ];
            }
        }

        $cleanEnabled = [
            'agent' => (bool) $validated['enabled']['agent'],
            'text' => (bool) $validated['enabled']['text'],
            'image' => (bool) $validated['enabled']['image'],
        ];

        Setting::setMany([
            'ai.role_enabled' => json_encode($cleanEnabled) ?: '{}',
            'ai.role_routes' => json_encode($cleanRoutes) ?: '{}',
        ], $uid);

        Cache::flush();

        return response()->json([
            'ok' => true,
            'enabled' => $this->bulkAiService->getRoleStatuses($uid),
            'routes' => $this->bulkAiService->getRoleRoutes($uid),
            'message' => 'Routing & Switcher AI berhasil disimpan.',
        ]);
    }

    /**
     * Test any saved or unsaved AI provider specification across supported protocols.
     */
    public function testAiProvider(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', 'min:1'],
            'preset_key' => ['nullable', 'string', 'max:60'],
            'driver' => ['required', Rule::in(AiProvider::DRIVERS)],
            'base_url' => ['nullable', 'string', 'max:255'],
            'account_id' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'text_model' => ['nullable', 'string', 'max:150'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['nullable', 'integer', 'min:1', 'max:128000'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:300'],
            'extra_headers' => ['nullable'],
            'prompt' => ['nullable', 'string', 'max:500'],
        ]);

        $existing = null;
        if (! empty($validated['provider_id']) && AiProvider::tableReady()) {
            $existing = AiProvider::query()->find((int) $validated['provider_id']);
            if ($existing && ! $this->canAccessAiProvider($request, $existing)) {
                return response()->json(['ok' => false, 'message' => 'Tidak diizinkan menguji provider ini.'], 403);
            }
        }

        $extraHeaders = [];
        if (array_key_exists('extra_headers', $validated) && $validated['extra_headers'] !== null && $validated['extra_headers'] !== '') {
            try {
                $extraHeaders = $this->parseExtraHeaders($validated['extra_headers']);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
        } elseif ($existing && is_array($existing->extra_headers)) {
            $extraHeaders = $existing->extra_headers;
        }

        $apiKey = trim((string) ($validated['api_key'] ?? ''));
        if ($apiKey === '' && $existing) {
            $apiKey = (string) ($existing->api_key ?? '');
        }

        $spec = [
            'driver' => $validated['driver'],
            'preset_key' => (string) ($validated['preset_key'] ?? ($existing?->preset_key ?? 'custom')),
            'base_url' => trim((string) ($validated['base_url'] ?? ($existing?->base_url ?? ''))),
            'account_id' => trim((string) ($validated['account_id'] ?? ($existing?->account_id ?? ''))),
            'api_key' => $apiKey,
            'text_model' => trim((string) ($validated['text_model'] ?? ($existing?->text_model ?? ''))),
            'temperature' => $validated['temperature'] ?? ($existing?->temperature ?? 0.4),
            'max_tokens' => $validated['max_tokens'] ?? $existing?->max_tokens,
            'timeout_seconds' => $validated['timeout_seconds'] ?? ($existing?->timeout_seconds ?? 45),
            'extra_headers' => $extraHeaders,
        ];

        $prompt = trim((string) ($validated['prompt'] ?? ''));

        try {
            $result = $this->bulkAiService->testProviderSpec($spec, $prompt);
            if ($existing) {
                $existing->update([
                    'last_tested_at' => now(),
                    'last_test_ok' => true,
                    'last_test_message' => "OK ({$result['elapsed_ms']} ms)",
                ]);
            }

            return response()->json($result + ['provider' => $existing ? $this->serializeAiProvider($existing->fresh()) : null]);
        } catch (Throwable $e) {
            if ($existing) {
                $existing->update([
                    'last_tested_at' => now(),
                    'last_test_ok' => false,
                    'last_test_message' => mb_substr($e->getMessage(), 0, 240),
                ]);
            }

            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'provider' => $existing ? $this->serializeAiProvider($existing->fresh()) : null,
            ], 502);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAiProviderPayload(Request $request, bool $isUpdate): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'preset_key' => ['nullable', 'string', 'max:60'],
            'driver' => ['required', Rule::in(AiProvider::DRIVERS)],
            'base_url' => ['nullable', 'string', 'max:255'],
            'account_id' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'text_model' => ['nullable', 'string', 'max:150'],
            'image_model' => ['nullable', 'string', 'max:150'],
            'supports_text' => ['nullable', 'boolean'],
            'supports_image' => ['nullable', 'boolean'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['nullable', 'integer', 'min:1', 'max:128000'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:300'],
            'extra_headers' => ['nullable'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $driver = $validated['driver'];
        $baseUrl = trim((string) ($validated['base_url'] ?? ''));
        if ($baseUrl !== '' && ! preg_match('/^https?:\/\//i', $baseUrl)) {
            abort(response()->json(['message' => 'Base URL harus diawali http:// atau https://'], 422));
        }

        $extraHeaders = null;
        if (array_key_exists('extra_headers', $validated) && $validated['extra_headers'] !== null && $validated['extra_headers'] !== '') {
            try {
                $extraHeaders = $this->parseExtraHeaders($validated['extra_headers']);
            } catch (\InvalidArgumentException $e) {
                abort(response()->json(['message' => $e->getMessage()], 422));
            }
        }

        $supportsText = $request->has('supports_text') ? $request->boolean('supports_text') : true;
        $supportsImage = $request->has('supports_image') ? $request->boolean('supports_image') : false;
        if (! $supportsText && ! $supportsImage) {
            $supportsText = true;
        }

        $out = [
            'name' => trim($validated['name']),
            'preset_key' => trim((string) ($validated['preset_key'] ?? 'custom')) ?: 'custom',
            'driver' => $driver,
            'base_url' => $baseUrl !== '' ? rtrim($baseUrl, '/') : null,
            'account_id' => trim((string) ($validated['account_id'] ?? '')) ?: null,
            'text_model' => trim((string) ($validated['text_model'] ?? '')) ?: null,
            'image_model' => trim((string) ($validated['image_model'] ?? '')) ?: null,
            'supports_text' => $supportsText,
            'supports_image' => $supportsImage,
            'temperature' => isset($validated['temperature']) && $validated['temperature'] !== '' ? (float) $validated['temperature'] : 0.4,
            'max_tokens' => isset($validated['max_tokens']) && $validated['max_tokens'] !== '' ? (int) $validated['max_tokens'] : null,
            'timeout_seconds' => isset($validated['timeout_seconds']) && $validated['timeout_seconds'] !== '' ? (int) $validated['timeout_seconds'] : 45,
            'extra_headers' => $extraHeaders !== [] ? $extraHeaders : null,
            'priority' => isset($validated['priority']) && $validated['priority'] !== '' ? (int) $validated['priority'] : 10,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'is_default' => $request->has('is_default') ? $request->boolean('is_default') : false,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
        ];

        if (! $isUpdate || array_key_exists('api_key', $validated)) {
            $out['api_key'] = trim((string) ($validated['api_key'] ?? ''));
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function parseExtraHeaders(mixed $raw): array
    {
        if (is_array($raw)) {
            $decoded = $raw;
        } else {
            $str = trim((string) $raw);
            if ($str === '') {
                return [];
            }
            $decoded = json_decode($str, true);
            if (! is_array($decoded)) {
                throw new \InvalidArgumentException('Extra Headers harus berupa JSON object yang valid (contoh: {"HTTP-Referer":"https://tebar.damaijaya.my.id"}).');
            }
        }

        $headers = [];
        foreach ($decoded as $k => $v) {
            if (is_string($k) && trim($k) !== '' && is_scalar($v)) {
                $headers[trim($k)] = trim((string) $v);
            }
        }

        return $headers;
    }

    private function canAccessAiProvider(Request $request, AiProvider $aiProvider): bool
    {
        $uid = $request->user()?->id;
        if ($aiProvider->user_id === null || (int) $aiProvider->user_id === 0) {
            return $request->user()?->isAdmin() ?? false;
        }

        return $uid !== null && (int) $aiProvider->user_id === (int) $uid;
    }

    private function syncProviderToLegacySettings(AiProvider $p): void
    {
        if ($p->driver === 'cloudflare') {
            $pairs = [
                'ai.provider' => 'cloudflare',
                'ai.cloudflare.account_id' => (string) ($p->account_id ?? ''),
                'ai.cloudflare.text_model' => (string) ($p->text_model ?? '@cf/meta/llama-3.3-70b-instruct-fp8-fast'),
                'ai.cloudflare.image_model' => (string) ($p->image_model ?? '@cf/black-forest-labs/flux-2-klein-9b'),
            ];
            if (! empty($p->api_key)) {
                $pairs['ai.cloudflare.api_token'] = (string) $p->api_key;
            }
            Setting::setMany($pairs);
        } elseif ($p->driver === 'openai') {
            $pairs = [
                'ai.provider' => 'openai',
                'ai.openai.base_url' => (string) ($p->base_url ?: 'https://api.openai.com/v1'),
                'ai.openai.text_model' => (string) ($p->text_model ?: 'gpt-4o-mini'),
                'ai.openai.image_model' => (string) ($p->image_model ?: 'gpt-image-1'),
            ];
            if (! empty($p->api_key)) {
                $pairs['ai.openai.api_key'] = (string) $p->api_key;
            }
            Setting::setMany($pairs);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAiProvider(AiProvider $p): array
    {
        $key = (string) ($p->api_key ?? '');

        return [
            'id' => $p->id,
            'name' => $p->name,
            'preset_key' => (string) ($p->preset_key ?: 'custom'),
            'driver' => $p->driver,
            'driver_label' => match ($p->driver) {
                'cloudflare' => 'Cloudflare Workers AI',
                'gemini' => 'Google Gemini',
                'anthropic' => 'Anthropic Claude',
                default => 'OpenAI-Compatible',
            },
            'base_url' => (string) ($p->base_url ?? ''),
            'account_id' => (string) ($p->account_id ?? ''),
            'has_api_key' => $key !== '',
            'masked_api_key' => $this->maskSecret($key),
            'text_model' => (string) ($p->text_model ?? ''),
            'image_model' => (string) ($p->image_model ?? ''),
            'supports_text' => (bool) $p->supports_text,
            'supports_image' => (bool) $p->supports_image,
            'temperature' => $p->temperature !== null ? (float) $p->temperature : 0.4,
            'max_tokens' => $p->max_tokens,
            'timeout_seconds' => (int) ($p->timeout_seconds ?: 45),
            'extra_headers' => $p->extra_headers ?? [],
            'priority' => (int) ($p->priority ?: 10),
            'is_active' => (bool) $p->is_active,
            'is_default' => (bool) $p->is_default,
            'notes' => (string) ($p->notes ?? ''),
            'last_tested_wib' => $p->last_tested_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
            'last_test_ok' => $p->last_test_ok,
            'last_test_message' => (string) ($p->last_test_message ?? ''),
        ];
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
        $alertsStatus = $cfg['is_configured'] && ($serverStatus['ok'] ?? false)
            ? $aiograpi->getAlertsWebhookStatus()
            : ['ok' => false, 'data' => [], 'message' => ''];

        return view('admin.instagram', [
            'activeNav' => 'admin.instagram',
            'payload' => ['source' => 'local'],
            'igSettings' => [
                'base_url' => $cfg['base_url'],
                'has_api_key' => $cfg['api_key'] !== '',
                'masked_api_key' => $this->maskSecret($cfg['api_key']),
            ],
            'serverStatus' => $serverStatus,
            'alertsStatus' => $alertsStatus,
        ]);
    }

    public function startAdminInstagramAlerts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'check_interval_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ]);

        $aiograpi = app(\App\Services\AiograpiService::class);
        $secret = $aiograpi->resolveOrCreateAlertsSecret();
        $webhookUrl = route('webhooks.aiograpi');
        $interval = (int) ($validated['check_interval_minutes'] ?? 0);

        $res = $aiograpi->startAlertsWebhook($webhookUrl, $secret, $interval);

        return response()->json([
            'ok' => $res['ok'],
            'message' => $res['ok']
                ? 'Webhook alert akun bermasalah aktif (mengirim ke '.$webhookUrl.').'
                : $res['message'],
            'data' => $res['body'],
        ], $res['ok'] ? 200 : 422);
    }

    public function stopAdminInstagramAlerts(): JsonResponse
    {
        $aiograpi = app(\App\Services\AiograpiService::class);
        $res = $aiograpi->stopAlertsWebhook();

        return response()->json([
            'ok' => $res['ok'],
            'message' => $res['ok']
                ? 'Webhook alert akun bermasalah dimatikan.'
                : $res['message'],
            'data' => $res['body'],
        ], $res['ok'] ? 200 : 422);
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
