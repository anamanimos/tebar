<?php

namespace App\Services;

use App\Models\AiProvider;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class BulkAiService
{
    /**
     * Resolve effective AI provider credentials from request/session override or config.
     *
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    public function resolveConfig(array $override = []): array
    {
        $uid = isset($override['user_id']) && is_numeric($override['user_id']) ? (int) $override['user_id'] : null;
        $stored = Setting::getMany([
            'ai.provider',
            'ai.openai.base_url',
            'ai.openai.api_key',
            'ai.openai.text_model',
            'ai.openai.image_model',
            'ai.cloudflare.account_id',
            'ai.cloudflare.api_token',
            'ai.cloudflare.text_model',
            'ai.cloudflare.image_model',
        ], $uid);

        $provider = trim((string) ($override['provider'] ?? ($stored['ai.provider'] ?? config('services.ai.default_provider', 'openai'))));
        if (! in_array($provider, ['openai', 'cloudflare'], true)) {
            $provider = 'openai';
        }

        $openaiOv = is_array($override['openai'] ?? null) ? $override['openai'] : [];
        $cloudflareOv = is_array($override['cloudflare'] ?? null) ? $override['cloudflare'] : [];

        $openai = [
            'base_url' => rtrim(trim((string) ($override['openai_base_url'] ?? ($openaiOv['base_url'] ?? ($stored['ai.openai.base_url'] ?? config('services.ai.openai.base_url', 'https://api.openai.com/v1'))))), '/'),
            'api_key' => trim((string) ($override['openai_api_key'] ?? ($openaiOv['api_key'] ?? ($stored['ai.openai.api_key'] ?? config('services.ai.openai.api_key', ''))))),
            'text_model' => trim((string) ($override['openai_text_model'] ?? ($openaiOv['text_model'] ?? ($stored['ai.openai.text_model'] ?? config('services.ai.openai.text_model', 'gpt-4o-mini'))))),
            'image_model' => trim((string) ($override['openai_image_model'] ?? ($openaiOv['image_model'] ?? ($stored['ai.openai.image_model'] ?? config('services.ai.openai.image_model', 'gpt-image-1'))))),
        ];

        $cloudflare = [
            'account_id' => trim((string) ($override['cloudflare_account_id'] ?? ($cloudflareOv['account_id'] ?? ($stored['ai.cloudflare.account_id'] ?? config('services.ai.cloudflare.account_id', ''))))),
            'api_token' => trim((string) ($override['cloudflare_api_token'] ?? ($cloudflareOv['api_token'] ?? ($stored['ai.cloudflare.api_token'] ?? config('services.ai.cloudflare.api_token', ''))))),
            'text_model' => ltrim(trim((string) ($override['cloudflare_text_model'] ?? ($cloudflareOv['text_model'] ?? ($stored['ai.cloudflare.text_model'] ?? config('services.ai.cloudflare.text_model', '@cf/meta/llama-3.3-70b-instruct-fp8-fast'))))), '/'),
            'image_model' => ltrim(trim((string) ($override['cloudflare_image_model'] ?? ($cloudflareOv['image_model'] ?? ($stored['ai.cloudflare.image_model'] ?? config('services.ai.cloudflare.image_model', '@cf/runwayml/stable-diffusion-v1-5-img2img'))))), '/'),
        ];

        return [
            'provider' => $provider,
            'openai' => $openai,
            'cloudflare' => $cloudflare,
        ];
    }

    /**
     * List saved AI providers for a user, importing legacy Setting credentials once if empty.
     *
     * @return EloquentCollection<int, AiProvider>
     */
    public function listProviders(?int $userId = null): EloquentCollection
    {
        if (! AiProvider::tableReady()) {
            return new EloquentCollection();
        }

        $uid = $userId ?? (auth()->check() ? (int) auth()->id() : null);
        $this->seedLegacySettingsIfNeeded($uid);

        return AiProvider::query()
            ->forOwner($uid)
            ->orderByDesc('is_default')
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    /**
     * Seed legacy settings into ai_providers once per user so existing configs remain visible & editable.
     */
    public function seedLegacySettingsIfNeeded(?int $userId = null): void
    {
        if (! AiProvider::tableReady()) {
            return;
        }

        $uid = $userId ?? (auth()->check() ? (int) auth()->id() : null);
        if (AiProvider::query()->forOwner($uid)->exists()) {
            return;
        }

        $stored = Setting::getMany([
            'ai.provider',
            'ai.openai.base_url',
            'ai.openai.api_key',
            'ai.openai.text_model',
            'ai.openai.image_model',
            'ai.cloudflare.account_id',
            'ai.cloudflare.api_token',
            'ai.cloudflare.text_model',
            'ai.cloudflare.image_model',
        ], $uid);

        $activeDriver = ($stored['ai.provider'] ?? 'openai') === 'cloudflare' ? 'cloudflare' : 'openai';
        $hasOpenAi = ! empty($stored['ai.openai.api_key'])
            || (! empty($stored['ai.openai.base_url']) && $stored['ai.openai.base_url'] !== 'https://api.openai.com/v1')
            || (! empty($stored['ai.openai.text_model']) && $stored['ai.openai.text_model'] !== 'gpt-4o-mini');
        $hasCloudflare = ! empty($stored['ai.cloudflare.api_token']) && ! empty($stored['ai.cloudflare.account_id']);

        if ($hasOpenAi) {
            $baseUrl = rtrim((string) ($stored['ai.openai.base_url'] ?? 'https://api.openai.com/v1'), '/');
            $isRap = str_contains($baseUrl, 'rapforum.online');
            AiProvider::query()->create([
                'user_id' => $uid,
                'name' => $isRap ? 'RapRouter (Migrasi)' : 'OpenAI Standard',
                'preset_key' => $isRap ? 'raprouter' : 'openai',
                'driver' => 'openai',
                'base_url' => $baseUrl,
                'api_key' => (string) ($stored['ai.openai.api_key'] ?? ''),
                'text_model' => (string) ($stored['ai.openai.text_model'] ?? 'gpt-4o-mini'),
                'image_model' => (string) ($stored['ai.openai.image_model'] ?? 'gpt-image-1'),
                'supports_text' => true,
                'supports_image' => ! $isRap && trim((string) ($stored['ai.openai.image_model'] ?? 'gpt-image-1')) !== '-',
                'temperature' => 0.4,
                'timeout_seconds' => 45,
                'priority' => 1,
                'is_active' => true,
                'is_default' => $activeDriver === 'openai' || ! $hasCloudflare,
            ]);
        }

        if ($hasCloudflare) {
            AiProvider::query()->create([
                'user_id' => $uid,
                'name' => 'Cloudflare Workers AI',
                'preset_key' => 'cloudflare',
                'driver' => 'cloudflare',
                'account_id' => (string) ($stored['ai.cloudflare.account_id'] ?? ''),
                'api_key' => (string) ($stored['ai.cloudflare.api_token'] ?? ''),
                'text_model' => ltrim((string) ($stored['ai.cloudflare.text_model'] ?? '@cf/meta/llama-3.3-70b-instruct-fp8-fast'), '/'),
                'image_model' => ltrim((string) ($stored['ai.cloudflare.image_model'] ?? '@cf/black-forest-labs/flux-2-klein-9b'), '/'),
                'supports_text' => true,
                'supports_image' => true,
                'temperature' => 0.4,
                'timeout_seconds' => 60,
                'priority' => 2,
                'is_active' => true,
                'is_default' => $activeDriver === 'cloudflare',
            ]);
        }
    }

    /**
     * Upsert legacy OpenAI / Cloudflare credentials saved via legacy POST /settings into ai_providers.
     *
     * @param  array<string, string>  $pairs
     */
    public function syncLegacySaveToProviders(array $pairs, ?int $userId = null): void
    {
        if (! AiProvider::tableReady()) {
            return;
        }

        $uid = $userId ?? (auth()->check() ? (int) auth()->id() : null);
        $activeDriver = ($pairs['ai.provider'] ?? 'openai') === 'cloudflare' ? 'cloudflare' : 'openai';

        if (isset($pairs['ai.openai.base_url']) || isset($pairs['ai.openai.api_key']) || isset($pairs['ai.openai.text_model'])) {
            $openAiRow = AiProvider::query()->forOwner($uid)->where('driver', 'openai')->orderBy('id')->first();
            $baseUrl = rtrim((string) ($pairs['ai.openai.base_url'] ?? ($openAiRow?->base_url ?: 'https://api.openai.com/v1')), '/');
            $data = [
                'name' => $openAiRow?->name ?: (str_contains($baseUrl, 'rapforum.online') ? 'RapRouter' : 'OpenAI Standard'),
                'preset_key' => $openAiRow?->preset_key ?: (str_contains($baseUrl, 'rapforum.online') ? 'raprouter' : 'openai'),
                'driver' => 'openai',
                'base_url' => $baseUrl,
                'text_model' => (string) ($pairs['ai.openai.text_model'] ?? ($openAiRow?->text_model ?: 'gpt-4o-mini')),
                'image_model' => (string) ($pairs['ai.openai.image_model'] ?? ($openAiRow?->image_model ?: 'gpt-image-1')),
                'supports_text' => true,
                'supports_image' => true,
                'is_active' => true,
                'is_default' => $activeDriver === 'openai',
            ];
            if (array_key_exists('ai.openai.api_key', $pairs)) {
                $data['api_key'] = $pairs['ai.openai.api_key'];
            }
            if ($openAiRow) {
                $openAiRow->update($data);
            } else {
                AiProvider::query()->create($data + ['user_id' => $uid, 'priority' => 1, 'temperature' => 0.4, 'timeout_seconds' => 45]);
            }
        }

        if (! empty($pairs['ai.cloudflare.account_id']) || array_key_exists('ai.cloudflare.api_token', $pairs)) {
            $cfRow = AiProvider::query()->forOwner($uid)->where('driver', 'cloudflare')->orderBy('id')->first();
            $data = [
                'name' => $cfRow?->name ?: 'Cloudflare Workers AI',
                'preset_key' => 'cloudflare',
                'driver' => 'cloudflare',
                'account_id' => (string) ($pairs['ai.cloudflare.account_id'] ?? ($cfRow?->account_id ?: '')),
                'text_model' => ltrim((string) ($pairs['ai.cloudflare.text_model'] ?? ($cfRow?->text_model ?: '@cf/meta/llama-3.3-70b-instruct-fp8-fast')), '/'),
                'image_model' => ltrim((string) ($pairs['ai.cloudflare.image_model'] ?? ($cfRow?->image_model ?: '@cf/black-forest-labs/flux-2-klein-9b')), '/'),
                'supports_text' => true,
                'supports_image' => true,
                'is_active' => true,
                'is_default' => $activeDriver === 'cloudflare',
            ];
            if (array_key_exists('ai.cloudflare.api_token', $pairs)) {
                $data['api_key'] = $pairs['ai.cloudflare.api_token'];
            }
            if ($cfRow) {
                $cfRow->update($data);
            } else {
                AiProvider::query()->create($data + ['user_id' => $uid, 'priority' => 2, 'temperature' => 0.4, 'timeout_seconds' => 60]);
            }
        }
    }

    /**
     * Resolve enabled statuses for the 3 AI switcher roles (agent, text, image).
     *
     * @return array{agent: bool, text: bool, image: bool}
     */
    public function getRoleStatuses(?int $userId = null): array
    {
        $uid = $userId ?? (auth()->check() ? (int) auth()->id() : null);
        $stored = Setting::getMany(['ai.role_enabled'], $uid);
        $raw = trim((string) ($stored['ai.role_enabled'] ?? ''));
        $decoded = $raw !== '' ? json_decode($raw, true) : null;

        return [
            'agent' => is_array($decoded) && array_key_exists('agent', $decoded) ? (bool) $decoded['agent'] : true,
            'text' => is_array($decoded) && array_key_exists('text', $decoded) ? (bool) $decoded['text'] : true,
            'image' => is_array($decoded) && array_key_exists('image', $decoded) ? (bool) $decoded['image'] : true,
        ];
    }

    /**
     * Resolve ordered failover routes per AI role for the Settings UI switcher & execution.
     *
     * @return array{agent: array<int, array{provider_id: int, model: string}>, text: array<int, array{provider_id: int, model: string}>, image: array<int, array{provider_id: int, model: string}>}
     */
    public function getRoleRoutes(?int $userId = null): array
    {
        $uid = $userId ?? (auth()->check() ? (int) auth()->id() : null);
        $providers = $this->listProviders($uid);
        $stored = Setting::getMany(['ai.role_routes'], $uid);
        $raw = trim((string) ($stored['ai.role_routes'] ?? ''));
        $decoded = $raw !== '' ? json_decode($raw, true) : null;

        $activeById = $providers->keyBy('id');
        $out = ['agent' => [], 'text' => [], 'image' => []];

        foreach (['agent', 'text', 'image'] as $role) {
            $savedList = is_array($decoded) && isset($decoded[$role]) && is_array($decoded[$role]) ? $decoded[$role] : [];
            $seen = [];
            foreach ($savedList as $item) {
                $pid = isset($item['provider_id']) ? (int) $item['provider_id'] : 0;
                if ($pid <= 0 || isset($seen[$pid]) || ! $activeById->has($pid)) {
                    continue;
                }
                $seen[$pid] = true;
                $out[$role][] = [
                    'provider_id' => $pid,
                    'model' => trim((string) ($item['model'] ?? '')),
                ];
            }

            if ($out[$role] === [] && $providers->isNotEmpty()) {
                $capable = $providers->filter(function (AiProvider $p) use ($role): bool {
                    if (! $p->is_active) {
                        return false;
                    }

                    return $role === 'image' ? (bool) $p->supports_image : (bool) $p->supports_text;
                });

                foreach ($capable as $p) {
                    $out[$role][] = [
                        'provider_id' => (int) $p->id,
                        'model' => $role === 'image' ? (string) ($p->image_model ?? '') : (string) ($p->text_model ?? ''),
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Resolve ordered active AI provider specs for text, agent, or image execution.
     *
     * @param  array<string, mixed>  $override
     * @return array<int, array<string, mixed>>
     */
    public function resolveExecutionChain(string $capability = 'text', ?int $userId = null, array $override = []): array
    {
        $uid = $userId ?? (isset($override['user_id']) && is_numeric($override['user_id']) ? (int) $override['user_id'] : (auth()->check() ? (int) auth()->id() : null));
        $hasExplicitOverride = ! empty($override['openai_api_key'])
            || ! empty($override['cloudflare_api_token'])
            || ! empty($override['openai']['api_key'])
            || ! empty($override['cloudflare']['api_token'])
            || ! empty($override['provider']);
        $role = strtolower(trim((string) ($override['role'] ?? ($capability === 'image' ? 'image' : 'text'))));
        if (! in_array($role, ['agent', 'text', 'image'], true)) {
            $role = $capability === 'image' ? 'image' : 'text';
        }

        if (! $hasExplicitOverride && empty($override['provider_id'])) {
            $statuses = $this->getRoleStatuses($uid);
            if (! ($statuses[$role] ?? true)) {
                $roleLabel = match ($role) {
                    'agent' => 'AI Agent & Chat CS',
                    'image' => 'AI Generate Gambar',
                    default => 'AI Copywriting & DM',
                };
                throw new RuntimeException("Fungsi {$roleLabel} sedang dimatikan pada Switcher Pengaturan AI.");
            }
        }

        $chain = [];
        if (! $hasExplicitOverride && AiProvider::tableReady()) {
            $this->seedLegacySettingsIfNeeded($uid);

            $activeRows = AiProvider::query()
                ->forOwner($uid)
                ->where('is_active', true)
                ->when($capability === 'image', fn ($q) => $q->where('supports_image', true), fn ($q) => $q->where('supports_text', true))
                ->orderByDesc('is_default')
                ->orderBy('priority')
                ->orderBy('id')
                ->get();

            $activeMap = $activeRows->keyBy('id');

            if (! empty($override['provider_id']) && $activeMap->has((int) $override['provider_id'])) {
                $chain[] = $this->providerModelToSpec($activeMap->get((int) $override['provider_id']));
            } else {
                $storedRaw = Setting::getMany(['ai.role_routes'], $uid)['ai.role_routes'] ?? '';
                $decodedRoutes = trim((string) $storedRaw) !== '' ? json_decode((string) $storedRaw, true) : null;
                $customRoleRoutes = is_array($decodedRoutes) && isset($decodedRoutes[$role]) && is_array($decodedRoutes[$role]) ? $decodedRoutes[$role] : [];

                $usedIds = [];
                foreach ($customRoleRoutes as $rItem) {
                    $pid = isset($rItem['provider_id']) ? (int) $rItem['provider_id'] : 0;
                    if ($pid <= 0 || isset($usedIds[$pid]) || ! $activeMap->has($pid)) {
                        continue;
                    }
                    $spec = $this->providerModelToSpec($activeMap->get($pid));
                    $routeModel = trim((string) ($rItem['model'] ?? ''));
                    if ($routeModel !== '') {
                        if ($capability === 'image') {
                            $spec['image_model'] = $routeModel;
                        } else {
                            $spec['text_model'] = $routeModel;
                        }
                    }
                    $chain[] = $spec;
                    $usedIds[$pid] = true;
                }

                // Append remaining active capable providers or use default priority order
                if ($chain === []) {
                    foreach ($activeRows as $p) {
                        $chain[] = $this->providerModelToSpec($p);
                    }
                }
            }
        }

        if ($chain === []) {
            $legacy = $this->resolveConfig(array_merge($override, $uid !== null ? ['user_id' => $uid] : []));
            if ($legacy['provider'] === 'cloudflare') {
                $chain[] = [
                    'id' => null,
                    'name' => 'Cloudflare Workers AI',
                    'preset_key' => 'cloudflare',
                    'driver' => 'cloudflare',
                    'base_url' => '',
                    'account_id' => (string) $legacy['cloudflare']['account_id'],
                    'api_key' => (string) $legacy['cloudflare']['api_token'],
                    'text_model' => (string) $legacy['cloudflare']['text_model'],
                    'image_model' => (string) $legacy['cloudflare']['image_model'],
                    'temperature' => 0.4,
                    'max_tokens' => null,
                    'timeout_seconds' => $capability === 'image' ? 90 : 45,
                    'extra_headers' => [],
                ];
            } else {
                $chain[] = [
                    'id' => null,
                    'name' => 'OpenAI Standard',
                    'preset_key' => 'openai',
                    'driver' => 'openai',
                    'base_url' => (string) $legacy['openai']['base_url'],
                    'account_id' => '',
                    'api_key' => (string) $legacy['openai']['api_key'],
                    'text_model' => (string) $legacy['openai']['text_model'],
                    'image_model' => (string) $legacy['openai']['image_model'],
                    'temperature' => 0.4,
                    'max_tokens' => null,
                    'timeout_seconds' => $capability === 'image' ? 90 : 45,
                    'extra_headers' => [],
                ];
            }
        }

        return $chain;
    }

    /**
     * @return array<string, mixed>
     */
    public function providerModelToSpec(AiProvider $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'preset_key' => (string) ($p->preset_key ?? 'custom'),
            'driver' => $p->driver,
            'base_url' => rtrim((string) ($p->base_url ?? ''), '/'),
            'account_id' => (string) ($p->account_id ?? ''),
            'api_key' => (string) ($p->api_key ?? ''),
            'text_model' => (string) ($p->text_model ?? ''),
            'image_model' => (string) ($p->image_model ?? ''),
            'temperature' => $p->temperature !== null ? (float) $p->temperature : 0.4,
            'max_tokens' => $p->max_tokens ? (int) $p->max_tokens : null,
            'timeout_seconds' => max(5, (int) ($p->timeout_seconds ?: 45)),
            'extra_headers' => is_array($p->extra_headers) ? $p->extra_headers : [],
        ];
    }

    /**
     * Replace template placeholders ({col_1}, {keyword}, {index}, {platform}, etc.) inside prompt text.
     *
     * @param  array<string, string>  $variables
     */
    public function interpolate(string $template, array $variables): string
    {
        $result = $template;
        foreach ($variables as $key => $value) {
            $result = str_replace('{'.$key.'}', (string) $value, $result);
        }

        return trim($result);
    }

    /**
     * Resolve nested Spintax patterns such as "{Halo|Hai {Kak|Teman}}" recursively.
     * Braces without "|" are preserved untouched.
     */
    public function resolveSpintax(string $text): string
    {
        $pattern = '/\{([^{}]*\|[^{}]*)\}/u';
        $current = $text;
        $guard = 0;

        while (preg_match($pattern, $current) && $guard < 30) {
            $current = (string) preg_replace_callback($pattern, function (array $m): string {
                $parts = explode('|', $m[1]);
                $choice = $parts[random_int(0, count($parts) - 1)];

                return $choice;
            }, $current);
            $guard++;
        }

        return trim(preg_replace('/[ \t]{2,}/', ' ', $current) ?? $current);
    }

    /**
     * Interpolate variables first (supporting variables inside spintax), then resolve spintax.
     *
     * @param  array<string, string>  $variables
     */
    public function interpolateAndSpin(string $template, array $variables): string
    {
        $interpolated = $this->interpolate($template, $variables);

        return $this->resolveSpintax($interpolated);
    }

    /**
     * Generate platform-tailored title, article/caption body, hashtags, and open-prompt filename.
     *
     * @param  array<string, mixed>  $aiConfig
     * @param  array<string, string>  $variables
     * @return array{title: string, caption: string, hashtags: string, filename: string}
     */
    public function generateTextAssets(
        array $aiConfig,
        string $captionPrompt,
        string $filenamePrompt,
        array $variables,
        bool $useAiText = true,
        string $extension = 'png',
        string $platform = 'instagram',
        string $titleTemplate = '',
        string $hashtagTemplate = ''
    ): array {
        $spunTitle = $this->interpolateAndSpin($titleTemplate, $variables);
        $spunBody = $this->interpolateAndSpin($captionPrompt, $variables);
        $spunTags = $this->interpolateAndSpin($hashtagTemplate, $variables);
        $spunFilenameRule = $this->interpolateAndSpin($filenamePrompt, $variables);
        $platformKey = strtolower(trim($platform)) ?: 'instagram';

        $platformRuleDesc = $this->platformCopyRule($platformKey);
        $titleMaxLen = match ($platformKey) {
            'tiktok' => 90,
            'youtube', 'pinterest' => 100,
            default => 120,
        };

        if (! $useAiText) {
            $fallbackName = $this->sanitizeFilename(
                $spunFilenameRule !== '' ? $spunFilenameRule : ($variables['keyword'] ?? 'post-'.($variables['index'] ?? '1')),
                $extension
            );
            $cleanTags = $this->limitHashtags($platformKey, $spunTags);
            $cleanTitle = $this->trimToLength($platformKey === 'youtube' ? str_replace(['<', '>'], '', $spunTitle) : $spunTitle, $titleMaxLen);
            $combined = $this->composePlatformCaption($platformKey, $cleanTitle, $spunBody, $cleanTags);

            return [
                'title' => $cleanTitle,
                'caption' => $combined,
                'hashtags' => $cleanTags,
                'filename' => $fallbackName,
            ];
        }

        $varsSummary = collect($variables)
            ->map(fn ($v, $k) => "- {$k}: {$v}")
            ->implode("\n");

        $systemPrompt = 'Kamu adalah asisten copywriter media sosial & SEO multi-platform dengan dukungan Spintax. '
            .'Selalu kembalikan JSON valid SAJA tanpa markdown code block, dengan key tepat: '
            .'{"title": "...", "caption": "...", "hashtags": "...", "filename": "..."}. '
            .'Aturan wajib: '
            .'(1) Pertahankan persis seluruh nomor telepon/WhatsApp, harga, link, dan info wajib dari user tanpa mengubah satu digit pun. '
            .'(2) Sesuaikan panjang, gaya bahasa, dan struktur artikel/caption dengan aturan platform tujuan. '
            .'(3) Jangan menulis ulang simbol {a|b} mentah; hasil harus natural dan unik. '
            .'(4) Untuk "filename", ikuti instruksi prompt terbuka penamaan file dalam huruf kecil, angka, dan tanda hubung (-), tanpa ekstensi file.';

        $userPrompt = "PLATFORM TUJUAN: {$platformKey} ({$platformRuleDesc})\n\n"
            ."DATA VARIABEL BARIS INI:\n{$varsSummary}\n\n"
            .($spunTitle !== '' ? "RANCANGAN / SPINTAX JUDUL:\n{$spunTitle}\n\n" : '')
            ."INSTRUKSI / SPINTAX ARTIKEL & CAPTION:\n{$spunBody}\n\n"
            .($spunTags !== '' ? "RANCANGAN / SPINTAX HASHTAG:\n{$spunTags}\n\n" : '')
            .'INSTRUKSI FORMAT NAMA FILE (PROMPT TERBUKA):'."\n"
            .($spunFilenameRule !== '' ? $spunFilenameRule : 'Buat slug huruf kecil dengan kata kunci utama dan nomor urut');

        $aiRes = $this->executeTextWithFallback(
            $systemPrompt,
            $userPrompt,
            null,
            isset($aiConfig['user_id']) ? (int) $aiConfig['user_id'] : null,
            [],
            $aiConfig
        );
        $raw = $aiRes['text'];

        $parsed = $this->extractJsonObject($raw);
        $title = $this->stringifyValue($parsed['title'] ?? $spunTitle);
        if ($platformKey === 'youtube') {
            $title = str_replace(['<', '>'], '', $title);
        }
        $title = $this->trimToLength($title, $titleMaxLen);
        $body = $this->stringifyValue($parsed['caption'] ?? ($parsed !== [] ? '' : $raw), "\n\n");
        $tags = $this->limitHashtags($platformKey, $this->stringifyValue($parsed['hashtags'] ?? $spunTags, ' '));
        if ($this->isDirectFilenamePattern($filenamePrompt, $spunFilenameRule)) {
            $rawFilename = $spunFilenameRule;
        } else {
            $rawFilename = $this->stringifyValue($parsed['filename'] ?? ($spunFilenameRule !== '' ? $spunFilenameRule : ($variables['keyword'] ?? 'post-'.($variables['index'] ?? '1'))), '-');
        }

        $finalCaption = $this->composePlatformCaption($platformKey, $title, $body, $tags);

        return [
            'title' => $title,
            'caption' => $finalCaption,
            'hashtags' => $tags,
            'filename' => $this->sanitizeFilename($rawFilename, $extension),
        ];
    }

    private function platformCopyRule(string $platform): string
    {
        return match ($platform) {
            'x' => 'Maksimal 280 karakter total termasuk hashtag. Padat, punchy, 1-2 hashtag.',
            'threads' => 'Maksimal 500 karakter total. Gaya percakapan natural, maksimal 1-3 hashtag.',
            'instagram' => 'Caption maksimal 2.200 karakter, fokus hook baris pertama, maksimal 5-15 hashtag relevan.',
            'tiktok' => 'Caption singkat menarik maks 2.200 karakter, sertakan CTA dan 3-6 hashtag trending.',
            'youtube' => 'Wajib isi title (1-100 karakter tanpa < atau >), deskripsi/artikel lengkap maks 5.000 karakter, tanpa < atau >.',
            'pinterest' => 'Judul Pin 1-100 karakter menarik klik, deskripsi informatif maks 800 karakter + hashtag.',
            'linkedin', 'linkedin_page' => 'Judul/hook kuat + artikel terstruktur informatif maks 3.000 karakter + 3-5 hashtag profesional.',
            'telegram' => 'Maksimal 1.024 karakter (karena mengirim media). Jelas dengan CTA langsung.',
            default => 'Artikel/caption menarik dengan CTA dan hashtag yang sesuai platform.',
        };
    }

    private function composePlatformCaption(string $platform, string $title, string $body, string $hashtags): string
    {
        $maxLen = match ($platform) {
            'x' => 280,
            'threads' => 500,
            'pinterest' => 800,
            'telegram' => 1024,
            'discord' => 2000,
            'instagram', 'tiktok' => 2200,
            'linkedin', 'linkedin_page' => 3000,
            'youtube' => 5000,
            default => 5000,
        };

        $parts = [];
        // YouTube & Pinterest send `title` separately in targets[].options.title so keep caption focused on article+hashtags
        if ($title !== '' && ! in_array($platform, ['youtube', 'pinterest'], true)) {
            if ($body === '' || ! str_starts_with(mb_strtolower($body), mb_strtolower(mb_substr($title, 0, 20)))) {
                $parts[] = $title;
            }
        }
        if ($body !== '') {
            $parts[] = $body;
        }
        if ($hashtags !== '') {
            // Avoid duplicating hashtags if body already ends with them
            if ($body === '' || ! str_contains($body, $hashtags)) {
                $parts[] = $hashtags;
            }
        }

        $combined = trim(implode("\n\n", $parts));
        if ($platform === 'youtube') {
            $combined = str_replace(['<', '>'], '', $combined);
        }

        return $this->trimToLength($combined, $maxLen);
    }

    private function trimToLength(string $text, int $limit): string
    {
        $trimmed = trim($text);
        if (mb_strlen($trimmed) <= $limit) {
            return $trimmed;
        }

        return rtrim(mb_substr($trimmed, 0, max(1, $limit - 1))).'…';
    }

    /**
     * Normalize hashtag segments and enforce maximum hashtag counts per platform.
     */
    private function limitHashtags(string $platform, string $rawHashtags): string
    {
        $clean = trim($rawHashtags);
        if ($clean === '') {
            return '';
        }

        $maxTags = match ($platform) {
            'x' => 3,
            'threads' => 3,
            'linkedin', 'linkedin_page' => 5,
            default => 30,
        };

        $tags = [];
        if (str_contains($clean, '#')) {
            foreach (explode('#', $clean) as $part) {
                $token = preg_replace('/[^\p{L}\p{N}_]/u', '', trim($part)) ?? '';
                if ($token !== '') {
                    $tags[] = '#'.$token;
                }
            }
        } else {
            foreach (preg_split('/[\s,]+/', $clean) ?: [] as $part) {
                $token = preg_replace('/[^\p{L}\p{N}_]/u', '', trim($part)) ?? '';
                if ($token !== '') {
                    $tags[] = '#'.$token;
                }
            }
        }

        return implode(' ', array_slice(array_values(array_unique($tags)), 0, $maxTags));
    }

    /**
     * Generate an image variation using Option A (AI pure preservation) or Option B (Hybrid + GD overlay).
     *
     * @param  array<string, mixed>  $aiConfig
     * @param  array<string, mixed>  $options
     */
    public function generateImageAsset(
        array $aiConfig,
        string $referenceBytes,
        string $referenceFilename,
        array $options,
        array $variables
    ): string {
        $mode = ($options['image_mode'] ?? 'option_a') === 'option_b' ? 'option_b' : 'option_a';
        $useAiImage = (bool) ($options['use_ai_image'] ?? true);
        $imagePrompt = $this->interpolateAndSpin((string) ($options['image_prompt'] ?? ''), $variables);
        $fixedRules = $this->interpolateAndSpin((string) ($options['fixed_rules'] ?? ''), $variables);
        $bannerText = $this->interpolateAndSpin((string) ($options['banner_text'] ?? ''), $variables);
        $bannerPosition = ($options['banner_position'] ?? 'bottom') === 'top' ? 'top' : 'bottom';
        $overlayBytes = $options['overlay_bytes'] ?? null;

        $baseBytes = $referenceBytes;

        if ($useAiImage) {
            $imageChain = $this->resolveExecutionChain(
                'image',
                isset($aiConfig['user_id']) ? (int) $aiConfig['user_id'] : null,
                $aiConfig
            );
            $primaryImageSpec = $imageChain[0] ?? null;
            $effectiveProvider = $primaryImageSpec['driver'] ?? ($aiConfig['provider'] ?? 'openai');
            $effectiveCf = $effectiveProvider === 'cloudflare'
                ? [
                    'account_id' => (string) ($primaryImageSpec['account_id'] ?? $aiConfig['cloudflare']['account_id']),
                    'api_token' => (string) ($primaryImageSpec['api_key'] ?? $aiConfig['cloudflare']['api_token']),
                    'image_model' => (string) ($primaryImageSpec['image_model'] ?: ($aiConfig['cloudflare']['image_model'] ?? '@cf/black-forest-labs/flux-2-klein-9b')),
                ]
                : $aiConfig['cloudflare'];
            $effectiveOpenAi = $effectiveProvider === 'openai'
                ? [
                    'base_url' => (string) ($primaryImageSpec['base_url'] ?: ($aiConfig['openai']['base_url'] ?? 'https://api.openai.com/v1')),
                    'api_key' => (string) ($primaryImageSpec['api_key'] ?: ($aiConfig['openai']['api_key'] ?? '')),
                    'image_model' => (string) ($primaryImageSpec['image_model'] ?: ($aiConfig['openai']['image_model'] ?? 'gpt-image-1')),
                ]
                : $aiConfig['openai'];

            if ($effectiveProvider === 'cloudflare') {
                $cfModelLower = strtolower((string) ($effectiveCf['image_model'] ?? ''));
                $isFlux2 = str_contains($cfModelLower, 'flux-2');
                if ($mode === 'option_a') {
                    $baseEdit = $imagePrompt !== ''
                        ? $imagePrompt
                        : ($isFlux2
                            ? 'Create a subtle fresh lighting and color-graded social media promotional variation of the reference image while keeping all logos, phone numbers, product photos, and headline text strictly identical.'
                            : 'Buat variasi visual segar untuk media sosial dari gambar referensi ini.');
                    $fullPrompt = trim(
                        $baseEdit.' '
                        .($isFlux2 ? 'STRICTLY PRESERVE ALL NUMBERS AND TEXT: ' : 'ATURAN KETAT WAJIB DIPERTAHANKAN PERSIS (jangan ubah nomor WhatsApp, harga, brand, atau informasi inti): ')
                        .($fixedRules !== '' ? $fixedRules : ($isFlux2 ? 'Keep every phone/WhatsApp number, website domain, logo, and product card readable and unchanged.' : 'Pertahankan semua nomor telepon/WhatsApp, teks kontak, dan logo identik dengan gambar acuan.'))
                    );
                } else {
                    $baseBg = $imagePrompt !== ''
                        ? $imagePrompt
                        : 'Create a clean, modern studio promotional background scene with soft lighting suitable for an Indonesian apparel catalog banner.';
                    $fullPrompt = trim(
                        $baseBg.' '
                        .'Leave clean visual space at the '.($bannerPosition === 'top' ? 'top' : 'bottom').' for contact information overlay.'
                    );
                }
            } elseif ($mode === 'option_a') {
                $fullPrompt = trim(
                    ($imagePrompt !== '' ? $imagePrompt.' ' : 'Buat variasi visual segar untuk media sosial dari gambar referensi ini. ')
                    .'ATURAN KETAT WAJIB DIPERTAHANKAN PERSIS (jangan ubah nomor WhatsApp, harga, brand, atau informasi inti): '
                    .($fixedRules !== '' ? $fixedRules : 'Pertahankan semua nomor telepon/WhatsApp, teks kontak, dan logo identik dengan gambar acuan.')
                );
            } else {
                $fullPrompt = trim(
                    ($imagePrompt !== '' ? $imagePrompt.' ' : 'Buat variasi latar belakang, pencahayaan, dan suasana visual yang menarik dari produk pada gambar referensi. ')
                    .'Sisakan ruang visual bersih di bagian '.($bannerPosition === 'top' ? 'atas' : 'bawah').' untuk overlay informasi kontak.'
                );
            }

            $baseBytes = $effectiveProvider === 'cloudflare'
                ? $this->callCloudflareImage($effectiveCf, $referenceBytes, $fullPrompt, $mode)
                : $this->callOpenAiImageEdit($effectiveOpenAi, $referenceBytes, $referenceFilename, $fullPrompt);
        }

        if ($mode === 'option_b') {
            return $this->applyOptionBOverlay($baseBytes, $overlayBytes, $bannerText, $bannerPosition);
        }

        return $baseBytes;
    }

    /**
     * Option B Hybrid Compositor using PHP GD: keeps WA numbers & brand elements pixel-locked.
     */
    public function applyOptionBOverlay(
        string $baseImageBytes,
        ?string $overlayPngBytes = null,
        string $bannerText = '',
        string $bannerPosition = 'bottom'
    ): string {
        if (! function_exists('imagecreatefromstring')) {
            throw new RuntimeException('Ekstensi PHP GD dibutuhkan untuk Opsi B overlay.');
        }

        $canvas = @imagecreatefromstring($baseImageBytes);
        if ($canvas === false) {
            throw new RuntimeException('Gagal memproses gambar hasil generate dengan GD.');
        }

        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        $width = imagesx($canvas);
        $height = imagesy($canvas);

        if (is_string($overlayPngBytes) && $overlayPngBytes !== '') {
            $overlay = @imagecreatefromstring($overlayPngBytes);
            if ($overlay !== false) {
                $ow = imagesx($overlay);
                $oh = imagesy($overlay);
                imagecopyresampled($canvas, $overlay, 0, 0, 0, 0, $width, $height, $ow, $oh);
                imagedestroy($overlay);
            }
        }

        $cleanText = trim(preg_replace('/\s+/', ' ', $bannerText) ?? '');
        if ($cleanText !== '') {
            $barHeight = max(54, (int) round($height * 0.11));
            $y1 = $bannerPosition === 'top' ? 0 : max(0, $height - $barHeight);
            $y2 = min($height, $y1 + $barHeight);

            // Deep emerald translucent backdrop matching brand identity
            $bgColor = imagecolorallocatealpha($canvas, 6, 95, 70, 12);
            $accentColor = imagecolorallocate($canvas, 16, 185, 129);
            $white = imagecolorallocate($canvas, 255, 255, 255);

            imagefilledrectangle($canvas, 0, $y1, $width, $y2, $bgColor);
            $stripeY = $bannerPosition === 'top' ? $y2 - 3 : $y1;
            imagefilledrectangle($canvas, 0, $stripeY, $width, $stripeY + 3, $accentColor);

            // Fit clean bitmap text centered inside the protected bar (safe even without external TTF font files)
            $font = 5;
            $lines = explode("\n", wordwrap($cleanText, max(28, (int) floor(($width - 40) / 10)), "\n", true));
            $lines = array_slice($lines, 0, 2);
            $lineH = imagefontheight($font) + 4;
            $totalH = count($lines) * $lineH;
            $startY = (int) ($y1 + (($y2 - $y1 - $totalH) / 2));

            foreach ($lines as $i => $line) {
                $textW = strlen($line) * imagefontwidth($font);
                $x = max(12, (int) (($width - $textW) / 2));
                $y = $startY + ($i * $lineH);
                imagestring($canvas, $font, $x, $y, $line, $white);
            }
        }

        ob_start();
        imagepng($canvas);
        $out = (string) ob_get_clean();
        imagedestroy($canvas);

        return $out;
    }

    /**
     * Sanitize an AI-generated or templated filename into a safe slug with extension.
     */
    public function sanitizeFilename(string $raw, string $extension = 'png'): string
    {
        $ext = ltrim(strtolower(pathinfo($extension, PATHINFO_EXTENSION) ?: $extension), '.');
        if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            $ext = 'png';
        }

        $withoutExt = preg_replace('/\.(png|jpe?g|webp|gif)$/i', '', trim($raw)) ?? $raw;
        $slug = Str::slug($withoutExt);
        if ($slug === '') {
            $slug = 'tebar-media-'.Str::lower(Str::random(6));
        }

        return Str::limit($slug, 80, '').'.'.$ext;
    }

    /**
     * @param  array<string, string>  $cfg
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function callOpenAiText(array $cfg, string $systemPrompt, string $userPrompt, array $history = []): string
    {
        if ($cfg['api_key'] === '') {
            throw new RuntimeException('API Key OpenAI-compatible belum diisi.');
        }

        $res = Http::withHeaders([
            'Authorization' => 'Bearer '.$cfg['api_key'],
            'Content-Type' => 'application/json',
        ])
            ->timeout(45)
            ->post($cfg['base_url'].'/chat/completions', [
                'model' => $cfg['text_model'] ?: 'gpt-4o-mini',
                'messages' => $this->buildChatMessages($systemPrompt, $userPrompt, $history),
                'temperature' => 0.4,
            ]);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('error.message') ?? $res->body());
            throw new RuntimeException('Error AI Text (OpenAI): '.$err);
        }

        $content = $res->json('choices.0.message.content');

        return $this->normalizeRawAiResponse($content);
    }

    /**
     * @param  array<string, string>  $cfg
     */
    private function callOpenAiImageEdit(array $cfg, string $referenceBytes, string $referenceFilename, string $prompt): string
    {
        if ($cfg['api_key'] === '') {
            throw new RuntimeException('API Key OpenAI-compatible belum diisi.');
        }

        $res = Http::withHeaders([
            'Authorization' => 'Bearer '.$cfg['api_key'],
        ])
            ->timeout(90)
            ->attach('image', $referenceBytes, $referenceFilename ?: 'reference.png')
            ->post($cfg['base_url'].'/images/edits', [
                'model' => $cfg['image_model'] ?: 'gpt-image-1',
                'prompt' => $prompt,
                'n' => 1,
            ]);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('error.message') ?? $res->body());
            throw new RuntimeException('Error AI Image (OpenAI): '.$err);
        }

        $b64 = $res->json('data.0.b64_json');
        if (is_string($b64) && $b64 !== '') {
            $decoded = base64_decode($b64, true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        $url = $res->json('data.0.url');
        if (is_string($url) && $url !== '') {
            $dl = Http::timeout(45)->get($url);
            if ($dl->successful()) {
                return $dl->body();
            }
        }

        throw new RuntimeException('Respon gambar dari provider OpenAI tidak berisi data/URL gambar.');
    }

    /**
     * @param  array<string, string>  $cfg
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function callCloudflareText(array $cfg, string $systemPrompt, string $userPrompt, array $history = []): string
    {
        if ($cfg['account_id'] === '' || $cfg['api_token'] === '') {
            throw new RuntimeException('Cloudflare Account ID dan API Token wajib diisi.');
        }

        $endpoint = sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/ai/run/%s',
            urlencode($cfg['account_id']),
            $cfg['text_model'] ?: '@cf/meta/llama-3.3-70b-instruct-fp8-fast'
        );

        $res = Http::withHeaders([
            'Authorization' => 'Bearer '.$cfg['api_token'],
            'Content-Type' => 'application/json',
        ])
            ->timeout(45)
            ->post($endpoint, [
                'messages' => $this->buildChatMessages($systemPrompt, $userPrompt, $history),
            ]);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('errors.0.message') ?? $res->body());
            throw new RuntimeException('Error AI Text (Cloudflare): '.$err);
        }

        $respVal = $res->json('result.response') ?? $res->json('result.choices.0.message.content');

        return $this->normalizeRawAiResponse($respVal);
    }

    /**
     * Build OpenAI-compatible multi-turn messages array (system + bounded history + current user message).
     *
     * @param  array<int, array{role?: string, content?: string}>  $history
     * @return array<int, array{role: string, content: string}>
     */
    private function buildChatMessages(string $systemPrompt, string $userPrompt, array $history = []): array
    {
        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        $bounded = array_slice($history, -20);
        foreach ($bounded as $turn) {
            if (! is_array($turn)) {
                continue;
            }
            $role = strtolower(trim((string) ($turn['role'] ?? '')));
            $content = trim((string) ($turn['content'] ?? ''));
            if (! in_array($role, ['user', 'assistant'], true) || $content === '') {
                continue;
            }
            $messages[] = ['role' => $role, 'content' => $content];
        }

        $messages[] = ['role' => 'user', 'content' => $userPrompt];

        return $messages;
    }

    /**
     * Generate a plain chat reply using configured AI provider chain (with automatic failover across active providers).
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @param  array<string, mixed>  $override
     * @return array{reply: string, model: string, provider?: string}
     */
    public function generateChatReply(
        string $systemPrompt,
        string $userPrompt,
        ?string $modelOverride = null,
        ?int $userId = null,
        array $history = [],
        array $override = []
    ): array {
        $res = $this->executeTextWithFallback($systemPrompt, $userPrompt, $modelOverride, $userId, $history, $override);

        return [
            'reply' => trim($res['text']),
            'model' => $res['model'],
            'provider' => $res['provider_name'],
        ];
    }

    /**
     * Execute text generation across active provider specs with automatic failover.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @param  array<string, mixed>  $override
     * @return array{text: string, model: string, provider_name: string}
     */
    public function executeTextWithFallback(
        string $systemPrompt,
        string $userPrompt,
        ?string $modelOverride = null,
        ?int $userId = null,
        array $history = [],
        array $override = []
    ): array {
        $chain = $this->resolveExecutionChain('text', $userId, $override);
        $errors = [];

        foreach ($chain as $idx => $spec) {
            $candidate = $spec;
            if ($idx === 0 && $modelOverride !== null && trim($modelOverride) !== '') {
                $candidate['text_model'] = trim($modelOverride);
            }
            if (! empty($override['max_tokens']) && (int) $override['max_tokens'] > 0) {
                $candidate['max_tokens'] = max((int) ($candidate['max_tokens'] ?? 0), (int) $override['max_tokens']);
            }

            try {
                $out = $this->callProviderText($candidate, $systemPrompt, $userPrompt, $history);

                return [
                    'text' => $out['text'],
                    'model' => $out['model'],
                    'provider_name' => (string) ($candidate['name'] ?? $candidate['driver']),
                ];
            } catch (Throwable $e) {
                $errors[] = (($candidate['name'] ?? $candidate['driver']).': '.$e->getMessage());
                if (count($chain) === 1 || $idx === count($chain) - 1) {
                    if (count($errors) > 1) {
                        throw new RuntimeException(implode(' | Fallback -> ', $errors));
                    }
                    throw new RuntimeException($e->getMessage(), 0, $e);
                }
            }
        }

        throw new RuntimeException('Belum ada provider AI aktif yang terkonfigurasi.');
    }

    /**
     * Test a single provider spec synchronously for Settings UI verification.
     *
     * @param  array<string, mixed>  $spec
     * @return array{ok: bool, driver: string, model: string, reply: string, elapsed_ms: int}
     */
    public function testProviderSpec(array $spec, string $prompt): array
    {
        $startedAt = microtime(true);
        $out = $this->callProviderText(
            $spec,
            'Jawab ringkas dalam Bahasa Indonesia.',
            $prompt !== '' ? $prompt : 'Balas singkat maksimal 1 kalimat: Koneksi AI TEBAR berhasil terhubung.'
        );
        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

        return [
            'ok' => true,
            'driver' => (string) ($spec['driver'] ?? 'openai'),
            'model' => $out['model'],
            'reply' => trim($out['text']) !== '' ? trim($out['text']) : '(Respon kosong dari model)',
            'elapsed_ms' => $elapsedMs,
        ];
    }

    /**
     * Dispatch a text generation call according to provider driver specification.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{text: string, model: string}
     */
    public function callProviderText(array $spec, string $systemPrompt, string $userPrompt, array $history = []): array
    {
        $driver = strtolower(trim((string) ($spec['driver'] ?? 'openai')));

        return match ($driver) {
            'cloudflare' => [
                'text' => $this->callCloudflareSpecText($spec, $systemPrompt, $userPrompt, $history),
                'model' => ltrim((string) ($spec['text_model'] ?: '@cf/meta/llama-3.3-70b-instruct-fp8-fast'), '/'),
            ],
            'gemini' => $this->callGeminiText($spec, $systemPrompt, $userPrompt, $history),
            'anthropic' => $this->callAnthropicText($spec, $systemPrompt, $userPrompt, $history),
            default => [
                'text' => $this->callOpenAiSpecText($spec, $systemPrompt, $userPrompt, $history),
                'model' => (string) ($spec['text_model'] ?: 'gpt-4o-mini'),
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function callOpenAiSpecText(array $spec, string $systemPrompt, string $userPrompt, array $history = []): string
    {
        $baseUrl = rtrim((string) ($spec['base_url'] ?: 'https://api.openai.com/v1'), '/');
        $apiKey = trim((string) ($spec['api_key'] ?? ''));
        $isLocalHost = str_contains($baseUrl, '127.0.0.1') || str_contains($baseUrl, 'localhost') || ($spec['preset_key'] ?? '') === 'ollama';

        if ($apiKey === '' && ! $isLocalHost) {
            throw new RuntimeException('API Key OpenAI-compatible belum diisi.');
        }

        $headers = array_merge(
            is_array($spec['extra_headers'] ?? null) ? $spec['extra_headers'] : [],
            ['Content-Type' => 'application/json']
        );
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }

        $payload = [
            'model' => (string) ($spec['text_model'] ?: 'gpt-4o-mini'),
            'messages' => $this->buildChatMessages($systemPrompt, $userPrompt, $history),
            'temperature' => isset($spec['temperature']) && is_numeric($spec['temperature']) ? (float) $spec['temperature'] : 0.4,
        ];
        if (! empty($spec['max_tokens']) && (int) $spec['max_tokens'] > 0) {
            $payload['max_tokens'] = (int) $spec['max_tokens'];
        }

        $timeout = max(5, (int) ($spec['timeout_seconds'] ?? 45));
        $res = Http::withHeaders($headers)->timeout($timeout)->post($baseUrl.'/chat/completions', $payload);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('error.message') ?? $res->body());
            throw new RuntimeException('Error AI Text (OpenAI): '.$err);
        }

        return $this->normalizeRawAiResponse($res->json('choices.0.message.content'));
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function callCloudflareSpecText(array $spec, string $systemPrompt, string $userPrompt, array $history = []): string
    {
        $accountId = trim((string) ($spec['account_id'] ?? ''));
        $apiToken = trim((string) ($spec['api_key'] ?? ''));
        $model = ltrim(trim((string) ($spec['text_model'] ?? '')), '/') ?: '@cf/meta/llama-3.3-70b-instruct-fp8-fast';

        if ($accountId === '' || $apiToken === '') {
            throw new RuntimeException('Cloudflare Account ID dan API Token wajib diisi.');
        }

        $endpoint = sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/ai/run/%s',
            urlencode($accountId),
            $model
        );

        $payload = [
            'messages' => $this->buildChatMessages($systemPrompt, $userPrompt, $history),
            // Cloudflare Workers AI defaults to 256 tokens if omitted, which truncates JSON outputs.
            'max_tokens' => ! empty($spec['max_tokens']) && (int) $spec['max_tokens'] > 0 ? (int) $spec['max_tokens'] : 1800,
        ];
        if (isset($spec['temperature']) && is_numeric($spec['temperature'])) {
            $payload['temperature'] = (float) $spec['temperature'];
        }

        $timeout = max(5, (int) ($spec['timeout_seconds'] ?? 45));
        $res = Http::withHeaders([
            'Authorization' => 'Bearer '.$apiToken,
            'Content-Type' => 'application/json',
        ])->timeout($timeout)->post($endpoint, $payload);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('errors.0.message') ?? $res->body());
            throw new RuntimeException('Error AI Text (Cloudflare): '.$err);
        }

        $respVal = $res->json('result.response') ?? $res->json('result.choices.0.message.content');

        return $this->normalizeRawAiResponse($respVal);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{text: string, model: string}
     */
    private function callGeminiText(array $spec, string $systemPrompt, string $userPrompt, array $history = []): array
    {
        $apiKey = trim((string) ($spec['api_key'] ?? ''));
        if ($apiKey === '') {
            throw new RuntimeException('API Key Google Gemini wajib diisi.');
        }

        $baseUrl = rtrim((string) ($spec['base_url'] ?: 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $model = preg_replace('/^models\//', '', trim((string) ($spec['text_model'] ?: 'gemini-2.5-flash'))) ?: 'gemini-2.5-flash';

        $contents = [];
        foreach (array_slice($history, -20) as $turn) {
            if (! is_array($turn)) {
                continue;
            }
            $role = strtolower(trim((string) ($turn['role'] ?? '')));
            $text = trim((string) ($turn['content'] ?? ''));
            if ($text === '' || ! in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            $contents[] = [
                'role' => $role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $text]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $userPrompt]],
        ];

        $genConfig = [
            'temperature' => isset($spec['temperature']) && is_numeric($spec['temperature']) ? (float) $spec['temperature'] : 0.4,
        ];
        if (! empty($spec['max_tokens']) && (int) $spec['max_tokens'] > 0) {
            $genConfig['maxOutputTokens'] = (int) $spec['max_tokens'];
        }

        $headers = array_merge(
            is_array($spec['extra_headers'] ?? null) ? $spec['extra_headers'] : [],
            ['Content-Type' => 'application/json']
        );

        $url = $baseUrl.'/models/'.urlencode($model).':generateContent?key='.urlencode($apiKey);
        $timeout = max(5, (int) ($spec['timeout_seconds'] ?? 45));
        $res = Http::withHeaders($headers)->timeout($timeout)->post($url, [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => $contents,
            'generationConfig' => $genConfig,
        ]);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('error.message') ?? $res->body());
            throw new RuntimeException('Error AI Text (Gemini): '.$err);
        }

        $parts = $res->json('candidates.0.content.parts', []);
        $chunks = [];
        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (is_array($part) && isset($part['text'])) {
                    $chunks[] = (string) $part['text'];
                }
            }
        }

        return [
            'text' => trim(implode("\n", $chunks)),
            'model' => $model,
        ];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{text: string, model: string}
     */
    private function callAnthropicText(array $spec, string $systemPrompt, string $userPrompt, array $history = []): array
    {
        $apiKey = trim((string) ($spec['api_key'] ?? ''));
        if ($apiKey === '') {
            throw new RuntimeException('API Key Anthropic wajib diisi.');
        }

        $baseUrl = rtrim((string) ($spec['base_url'] ?: 'https://api.anthropic.com/v1'), '/');
        $model = trim((string) ($spec['text_model'] ?: 'claude-3-5-haiku-latest')) ?: 'claude-3-5-haiku-latest';

        $messages = [];
        foreach (array_slice($history, -20) as $turn) {
            if (! is_array($turn)) {
                continue;
            }
            $role = strtolower(trim((string) ($turn['role'] ?? '')));
            $text = trim((string) ($turn['content'] ?? ''));
            if ($text !== '' && in_array($role, ['user', 'assistant'], true)) {
                $messages[] = ['role' => $role, 'content' => $text];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $userPrompt];

        $headers = array_merge(
            is_array($spec['extra_headers'] ?? null) ? $spec['extra_headers'] : [],
            [
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
                'Content-Type' => 'application/json',
            ]
        );

        $payload = [
            'model' => $model,
            'system' => $systemPrompt,
            'messages' => $messages,
            'max_tokens' => ! empty($spec['max_tokens']) && (int) $spec['max_tokens'] > 0 ? (int) $spec['max_tokens'] : 1024,
        ];
        if (isset($spec['temperature']) && is_numeric($spec['temperature'])) {
            $payload['temperature'] = max(0.0, min(1.0, (float) $spec['temperature']));
        }

        $timeout = max(5, (int) ($spec['timeout_seconds'] ?? 45));
        $res = Http::withHeaders($headers)->timeout($timeout)->post($baseUrl.'/messages', $payload);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('error.message') ?? $res->body());
            throw new RuntimeException('Error AI Text (Anthropic): '.$err);
        }

        $blocks = $res->json('content', []);
        $chunks = [];
        if (is_array($blocks)) {
            foreach ($blocks as $block) {
                if (is_array($block) && ($block['type'] ?? '') === 'text' && isset($block['text'])) {
                    $chunks[] = (string) $block['text'];
                }
            }
        }

        return [
            'text' => trim(implode("\n", $chunks)),
            'model' => $model,
        ];
    }

    /**
     * @param  array<string, string>  $cfg
     */
    private function callCloudflareImage(array $cfg, string $referenceBytes, string $prompt, string $mode): string
    {
        if ($cfg['account_id'] === '' || $cfg['api_token'] === '') {
            throw new RuntimeException('Cloudflare Account ID dan API Token wajib diisi.');
        }

        $model = $cfg['image_model'] ?: '@cf/runwayml/stable-diffusion-v1-5-img2img';
        $lowerModel = strtolower($model);
        $endpoint = sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/ai/run/%s',
            urlencode($cfg['account_id']),
            $model
        );

        $isFlux2 = str_contains($lowerModel, 'flux-2');
        $isImg2Img = str_contains($lowerModel, 'img2img') || str_contains($lowerModel, 'inpaint');

        if (! $isFlux2 && ! $isImg2Img && $mode === 'option_a') {
            throw new RuntimeException(
                "Model {$model} adalah model Text-to-Image murni (tidak membaca gambar referensi). "
                .'Gunakan @cf/black-forest-labs/flux-2-klein-9b atau @cf/black-forest-labs/flux-2-dev di Pengaturan AI, '
                .'gunakan OpenAI gpt-image-1, atau matikan AI Gambar jika ingin memakai poster acuan persis.'
            );
        }

        if ($isFlux2) {
            $preparedBytes = $this->downscalePngForImg2Img($referenceBytes, 512);
            $res = Http::withHeaders([
                'Authorization' => 'Bearer '.$cfg['api_token'],
            ])
                ->timeout(90)
                ->attach('input_image_0', $preparedBytes, 'reference.png')
                ->post($endpoint, [
                    'prompt' => $prompt,
                ]);
        } else {
            $payload = ['prompt' => $prompt];
            if ($isImg2Img) {
                $preparedBytes = $this->downscalePngForImg2Img($referenceBytes, 512);
                $payload['image'] = array_values(unpack('C*', $preparedBytes) ?: []);
                $payload['strength'] = $mode === 'option_a' ? 0.35 : 0.55;
            }

            $res = Http::withHeaders([
                'Authorization' => 'Bearer '.$cfg['api_token'],
                'Content-Type' => 'application/json',
            ])
                ->timeout(90)
                ->post($endpoint, $payload);
        }

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('errors.0.message') ?? $res->body());
            throw new RuntimeException('Error AI Image (Cloudflare): '.$err);
        }

        $contentType = strtolower((string) $res->header('Content-Type'));
        if (str_starts_with($contentType, 'image/')) {
            return $res->body();
        }

        $b64 = $res->json('result.image');
        if (is_string($b64) && $b64 !== '') {
            $decoded = base64_decode($b64, true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        // Some Cloudflare endpoints return raw binary without an explicit image Content-Type header
        $rawBody = $res->body();
        if (str_starts_with($rawBody, "\x89PNG") || str_starts_with($rawBody, "\xFF\xD8\xFF")) {
            return $rawBody;
        }

        throw new RuntimeException('Respon gambar dari Cloudflare Workers AI tidak valid.');
    }

    /**
     * Resize image smoothly to maxDimension PNG so Cloudflare img2img byte array payloads stay lightweight.
     */
    private function downscalePngForImg2Img(string $bytes, int $maxDimension = 512): string
    {
        if (! function_exists('imagecreatefromstring')) {
            return $bytes;
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return $bytes;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, $maxDimension / max(1, $w, $h));
        $nw = max(64, (int) round($w * $scale));
        $nh = max(64, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagepng($dst);
        $out = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return $out !== '' ? $out : $bytes;
    }

    /**
     * Detect whether the user supplied a concrete slug pattern (no whitespace, e.g. "promo-{kata_kunci}-{kota}-{index}")
     * rather than a prose natural-language prompt for the LLM.
     */
    private function isDirectFilenamePattern(string $rawPrompt, string $interpolated): bool
    {
        $trimmedRaw = trim($rawPrompt);
        if ($trimmedRaw === '' || trim($interpolated) === '') {
            return false;
        }

        if (preg_match('/\s/', $trimmedRaw)) {
            return false;
        }

        return str_contains($trimmedRaw, '{') || str_contains($trimmedRaw, '-') || str_contains($trimmedRaw, '_');
    }

    /**
     * Normalize raw text or pre-parsed array payloads from AI providers into a JSON/text string.
     */
    private function normalizeRawAiResponse(mixed $raw): string
    {
        if (is_string($raw)) {
            return $raw;
        }
        if (is_array($raw)) {
            // Structured JSON object already decoded by Cloudflare Workers AI
            if (array_is_list($raw)) {
                return $this->stringifyValue($raw, "\n");
            }

            return (string) (json_encode($raw, JSON_UNESCAPED_UNICODE) ?: '');
        }

        return is_scalar($raw) ? (string) $raw : '';
    }

    /**
     * Safely coerce arbitrary scalar/array values from AI JSON into a trimmed string.
     */
    private function stringifyValue(mixed $val, string $separator = ' '): string
    {
        if (is_string($val)) {
            return trim($val);
        }
        if (is_scalar($val)) {
            return trim((string) $val);
        }
        if (is_array($val)) {
            $parts = [];
            foreach ($val as $item) {
                if (is_array($item) && isset($item['text'])) {
                    $str = $this->stringifyValue($item['text'], $separator);
                } else {
                    $str = $this->stringifyValue($item, $separator);
                }
                if ($str !== '') {
                    $parts[] = $str;
                }
            }

            return trim(implode($separator, $parts));
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonObject(string $raw): array
    {
        $clean = trim($raw);
        if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
