<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class BulkAiService
{
    /**
     * Catalog of supported AI providers and presets for Settings & Bulk Generator.
     *
     * @var array<string, array{
     *   key: string,
     *   label: string,
     *   badge: string,
     *   driver: string,
     *   default_base_url: string,
     *   default_text_model: string,
     *   default_image_model: string,
     *   image_endpoint: string,
     *   requires_api_key: bool,
     *   text_suggestions: array<int, string>,
     *   image_suggestions: array<int, string>,
     *   description: string
     * }>
     */
    public const PROVIDER_CATALOG = [
        'openai' => [
            'key' => 'openai',
            'label' => 'OpenAI Standard',
            'badge' => 'Populer',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.openai.com/v1',
            'default_text_model' => 'gpt-4o-mini',
            'default_image_model' => 'gpt-image-1',
            'image_endpoint' => 'auto',
            'requires_api_key' => true,
            'text_suggestions' => ['gpt-4o-mini', 'gpt-4.1-mini', 'gpt-4.1', 'gpt-4o', 'o4-mini'],
            'image_suggestions' => ['gpt-image-1', 'dall-e-3', 'dall-e-2'],
            'description' => 'Endpoint resmi OpenAI (GPT-4o / GPT Image 1 / DALL-E 3).',
        ],
        'cloudflare' => [
            'key' => 'cloudflare',
            'label' => 'Cloudflare Workers AI',
            'badge' => 'Edge AI',
            'driver' => 'cloudflare',
            'default_base_url' => 'https://api.cloudflare.com/client/v4',
            'default_text_model' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
            'default_image_model' => '@cf/black-forest-labs/flux-2-klein-9b',
            'image_endpoint' => 'cloudflare',
            'requires_api_key' => true,
            'text_suggestions' => [
                '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
                '@cf/meta/llama-3.1-8b-instruct-fast',
                '@cf/qwen/qwen2.5-72b-instruct',
                '@cf/google/gemma-3-12b-it',
                '@cf/deepseek-ai/deepseek-r1-distill-qwen-32b',
            ],
            'image_suggestions' => [
                '@cf/black-forest-labs/flux-2-klein-9b',
                '@cf/black-forest-labs/flux-2-klein-4b',
                '@cf/black-forest-labs/flux-2-dev',
                '@cf/black-forest-labs/flux-1-schnell',
                '@cf/bytedance/stable-diffusion-xl-lightning',
                '@cf/runwayml/stable-diffusion-v1-5-img2img',
            ],
            'description' => 'Model Llama, Qwen, DeepSeek & FLUX langsung di akun Cloudflare.',
        ],
        'gemini' => [
            'key' => 'gemini',
            'label' => 'Google Gemini',
            'badge' => 'Google',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'default_text_model' => 'gemini-2.5-flash',
            'default_image_model' => 'imagen-3.0-generate-002',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['gemini-2.5-flash', 'gemini-2.5-pro', 'gemini-2.0-flash', 'gemini-2.0-flash-lite'],
            'image_suggestions' => ['imagen-3.0-generate-002', 'gemini-2.5-flash-image', 'gemini-2.0-flash-exp-image-generation'],
            'description' => 'Google AI Studio via OpenAI compatibility endpoint.',
        ],
        'openrouter' => [
            'key' => 'openrouter',
            'label' => 'OpenRouter',
            'badge' => 'Multi-Model',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://openrouter.ai/api/v1',
            'default_text_model' => 'openai/gpt-4o-mini',
            'default_image_model' => 'openai/gpt-image-1',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => [
                'openai/gpt-4o-mini',
                'anthropic/claude-3.5-sonnet',
                'google/gemini-2.5-flash',
                'meta-llama/llama-3.3-70b-instruct',
                'deepseek/deepseek-chat',
            ],
            'image_suggestions' => ['openai/gpt-image-1', 'black-forest-labs/flux.1-schnell', 'google/gemini-2.5-flash-image-preview'],
            'description' => 'Satu API key untuk ratusan model Claude, GPT, Gemini, DeepSeek & FLUX.',
        ],
        'together' => [
            'key' => 'together',
            'label' => 'Together AI',
            'badge' => 'FLUX / LLM',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.together.xyz/v1',
            'default_text_model' => 'meta-llama/Llama-3.3-70B-Instruct-Turbo',
            'default_image_model' => 'black-forest-labs/FLUX.1-schnell',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['meta-llama/Llama-3.3-70B-Instruct-Turbo', 'Qwen/Qwen2.5-72B-Instruct-Turbo', 'deepseek-ai/DeepSeek-V3'],
            'image_suggestions' => ['black-forest-labs/FLUX.1-schnell', 'black-forest-labs/FLUX.1-dev', 'black-forest-labs/FLUX.1-kontext-pro'],
            'description' => 'Hosting cepat untuk Llama 3.3, Qwen 2.5, dan FLUX image models.',
        ],
        'groq' => [
            'key' => 'groq',
            'label' => 'Groq Cloud',
            'badge' => 'Ultra Cepat',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.groq.com/openai/v1',
            'default_text_model' => 'llama-3.3-70b-versatile',
            'default_image_model' => '',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'qwen/qwen3-32b', 'openai/gpt-oss-120b'],
            'image_suggestions' => [],
            'description' => 'Inferensi teks LPU super cepat untuk generate caption & artikel massal.',
        ],
        'deepseek' => [
            'key' => 'deepseek',
            'label' => 'DeepSeek',
            'badge' => 'Hemat Biaya',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.deepseek.com/v1',
            'default_text_model' => 'deepseek-chat',
            'default_image_model' => '',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['deepseek-chat', 'deepseek-reasoner'],
            'image_suggestions' => [],
            'description' => 'API resmi DeepSeek V3 / R1 yang sangat ekonomis untuk teks.',
        ],
        'xai' => [
            'key' => 'xai',
            'label' => 'xAI Grok',
            'badge' => 'Grok',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.x.ai/v1',
            'default_text_model' => 'grok-3-mini',
            'default_image_model' => 'grok-2-image',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['grok-3-mini', 'grok-3', 'grok-3-fast'],
            'image_suggestions' => ['grok-2-image'],
            'description' => 'Model Grok 3 (teks) dan Grok 2 Image dari xAI.',
        ],
        'mistral' => [
            'key' => 'mistral',
            'label' => 'Mistral AI',
            'badge' => 'Eropa',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.mistral.ai/v1',
            'default_text_model' => 'mistral-small-latest',
            'default_image_model' => '',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['mistral-small-latest', 'mistral-large-latest', 'ministral-8b-latest'],
            'image_suggestions' => [],
            'description' => 'API resmi Mistral untuk copywriting multibahasa.',
        ],
        'fireworks' => [
            'key' => 'fireworks',
            'label' => 'Fireworks AI',
            'badge' => 'Teks + FLUX',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.fireworks.ai/inference/v1',
            'default_text_model' => 'accounts/fireworks/models/llama-v3p3-70b-instruct',
            'default_image_model' => 'accounts/fireworks/models/flux-1-dev-fp8',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['accounts/fireworks/models/llama-v3p3-70b-instruct', 'accounts/fireworks/models/deepseek-v3'],
            'image_suggestions' => ['accounts/fireworks/models/flux-1-dev-fp8', 'accounts/fireworks/models/flux-1-schnell-fp8'],
            'description' => 'Serverless Llama, DeepSeek & FLUX berkecepatan tinggi.',
        ],
        'deepinfra' => [
            'key' => 'deepinfra',
            'label' => 'DeepInfra',
            'badge' => 'Teks + Gambar',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.deepinfra.com/v1/openai',
            'default_text_model' => 'meta-llama/Llama-3.3-70B-Instruct-Turbo',
            'default_image_model' => 'black-forest-labs/FLUX-1-dev',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['meta-llama/Llama-3.3-70B-Instruct-Turbo', 'Qwen/Qwen2.5-72B-Instruct'],
            'image_suggestions' => ['black-forest-labs/FLUX-1-dev', 'black-forest-labs/FLUX-1-schnell'],
            'description' => 'Endpoint OpenAI-compatible DeepInfra untuk LLM dan FLUX.',
        ],
        'siliconflow' => [
            'key' => 'siliconflow',
            'label' => 'SiliconFlow',
            'badge' => 'Qwen / Kolors',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://api.siliconflow.cn/v1',
            'default_text_model' => 'Qwen/Qwen2.5-72B-Instruct',
            'default_image_model' => 'black-forest-labs/FLUX.1-dev',
            'image_endpoint' => 'generations',
            'requires_api_key' => true,
            'text_suggestions' => ['Qwen/Qwen2.5-72B-Instruct', 'deepseek-ai/DeepSeek-V3'],
            'image_suggestions' => ['black-forest-labs/FLUX.1-dev', 'Kwai-Kolors/Kolors'],
            'description' => 'Provider Qwen, DeepSeek & FLUX/Kolors API.',
        ],
        'pollinations' => [
            'key' => 'pollinations',
            'label' => 'Pollinations AI',
            'badge' => 'OpenAI Proxy',
            'driver' => 'openai_compatible',
            'default_base_url' => 'https://text.pollinations.ai/openai',
            'default_text_model' => 'openai',
            'default_image_model' => 'flux',
            'image_endpoint' => 'generations',
            'requires_api_key' => false,
            'text_suggestions' => ['openai', 'mistral', 'searchgpt'],
            'image_suggestions' => ['flux', 'turbo'],
            'description' => 'Endpoint gratis/eksperimental tanpa API key wajib.',
        ],
        'custom' => [
            'key' => 'custom',
            'label' => 'Custom Provider',
            'badge' => 'Bebas / Lokal',
            'driver' => 'openai_compatible',
            'default_base_url' => 'http://localhost:11434/v1',
            'default_text_model' => 'llama3.2',
            'default_image_model' => 'flux',
            'image_endpoint' => 'auto',
            'requires_api_key' => false,
            'text_suggestions' => ['llama3.2', 'qwen2.5:14b', 'gpt-4o-mini'],
            'image_suggestions' => ['gpt-image-1', 'dall-e-3', 'flux'],
            'description' => 'Ollama, LM Studio, LiteLLM, vLLM, LocalAI, atau reverse proxy OpenAI-compatible apa pun.',
        ],
    ];

    /**
     * Load user-defined dynamic custom AI providers from settings (`ai.custom_providers`).
     *
     * @return array<string, array{
     *   key: string,
     *   label: string,
     *   badge: string,
     *   driver: string,
     *   default_base_url: string,
     *   default_text_model: string,
     *   default_image_model: string,
     *   image_endpoint: string,
     *   requires_api_key: bool,
     *   is_custom: bool,
     *   text_suggestions: array<int, string>,
     *   image_suggestions: array<int, string>,
     *   description: string
     * }>
     */
    public function getCustomProviders(?int $settingsUserId = null): array
    {
        $uid = $settingsUserId ?? app(WorkspaceContextResolver::class)->effectiveSettingsUserId();
        $raw = Setting::getValue('ai.custom_providers', '[]', $uid);
        $decoded = json_decode((string) $raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = trim((string) ($item['id'] ?? $item['key'] ?? ''));
            $name = trim((string) ($item['name'] ?? $item['label'] ?? ''));
            if ($id === '' || $name === '' || array_key_exists($id, self::PROVIDER_CATALOG)) {
                continue;
            }
            $out[$id] = [
                'key' => $id,
                'label' => $name,
                'badge' => 'Custom',
                'driver' => 'openai_compatible',
                'default_base_url' => rtrim(trim((string) ($item['base_url'] ?? 'http://localhost:11434/v1')), '/'),
                'default_text_model' => trim((string) ($item['text_model'] ?? '')),
                'default_image_model' => trim((string) ($item['image_model'] ?? '')),
                'image_endpoint' => trim((string) ($item['image_endpoint'] ?? 'auto')) ?: 'auto',
                'requires_api_key' => false,
                'is_custom' => true,
                'text_suggestions' => [],
                'image_suggestions' => [],
                'description' => 'Custom Provider: '.rtrim(trim((string) ($item['base_url'] ?? '')), '/'),
            ];
        }

        return $out;
    }

    /**
     * Merged catalog of built-in providers and user's dynamic custom providers.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fullCatalog(?int $settingsUserId = null): array
    {
        return array_merge(self::PROVIDER_CATALOG, $this->getCustomProviders($settingsUserId));
    }

    public static function providerLabel(string $provider, ?int $settingsUserId = null): string
    {
        if (isset(self::PROVIDER_CATALOG[$provider]['label'])) {
            return self::PROVIDER_CATALOG[$provider]['label'];
        }

        $custom = app(self::class)->getCustomProviders($settingsUserId);

        return $custom[$provider]['label'] ?? ucfirst($provider);
    }

    /**
     * Resolve effective AI provider credentials from request/session override, per-provider DB settings, or config.
     *
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    public function resolveConfig(array $override = [], ?int $settingsUserId = null): array
    {
        $uid = $settingsUserId ?? app(WorkspaceContextResolver::class)->effectiveSettingsUserId();
        $catalog = $this->fullCatalog($uid);

        $keys = [
            'ai.provider',
            'ai.openai.base_url',
            'ai.openai.api_key',
            'ai.openai.text_model',
            'ai.openai.image_model',
            'ai.openai.image_endpoint',
            'ai.cloudflare.account_id',
            'ai.cloudflare.api_token',
            'ai.cloudflare.text_model',
            'ai.cloudflare.image_model',
        ];

        foreach (array_keys($catalog) as $pKey) {
            if ($pKey === 'cloudflare' || $pKey === 'openai') {
                continue;
            }
            $keys[] = "ai.preset.{$pKey}.base_url";
            $keys[] = "ai.preset.{$pKey}.api_key";
            $keys[] = "ai.preset.{$pKey}.text_model";
            $keys[] = "ai.preset.{$pKey}.image_model";
            $keys[] = "ai.preset.{$pKey}.image_endpoint";
        }

        $stored = Setting::getMany($keys, $uid);

        $provider = trim((string) ($override['provider'] ?? ($stored['ai.provider'] ?? config('services.ai.default_provider', 'openai'))));
        if (! array_key_exists($provider, $catalog)) {
            $provider = 'openai';
        }

        $openai = [
            'provider' => 'openai',
            'label' => self::PROVIDER_CATALOG['openai']['label'],
            'base_url' => rtrim(trim((string) ($override['openai_base_url'] ?? ($stored['ai.openai.base_url'] ?? config('services.ai.openai.base_url', 'https://api.openai.com/v1')))), '/'),
            'api_key' => trim((string) ($override['openai_api_key'] ?? ($stored['ai.openai.api_key'] ?? config('services.ai.openai.api_key', '')))),
            'text_model' => trim((string) ($override['openai_text_model'] ?? ($stored['ai.openai.text_model'] ?? config('services.ai.openai.text_model', 'gpt-4o-mini')))),
            'image_model' => trim((string) ($override['openai_image_model'] ?? ($stored['ai.openai.image_model'] ?? config('services.ai.openai.image_model', 'gpt-image-1')))),
            'image_endpoint' => trim((string) ($override['image_endpoint'] ?? ($stored['ai.openai.image_endpoint'] ?? 'auto'))),
            'requires_api_key' => true,
            'is_custom' => false,
        ];

        $cloudflare = [
            'provider' => 'cloudflare',
            'label' => self::PROVIDER_CATALOG['cloudflare']['label'],
            'account_id' => trim((string) ($override['cloudflare_account_id'] ?? ($stored['ai.cloudflare.account_id'] ?? config('services.ai.cloudflare.account_id', '')))),
            'api_token' => trim((string) ($override['cloudflare_api_token'] ?? ($stored['ai.cloudflare.api_token'] ?? config('services.ai.cloudflare.api_token', '')))),
            'text_model' => ltrim(trim((string) ($override['cloudflare_text_model'] ?? ($stored['ai.cloudflare.text_model'] ?? config('services.ai.cloudflare.text_model', '@cf/meta/llama-3.3-70b-instruct-fp8-fast')))), '/'),
            'image_model' => ltrim(trim((string) ($override['cloudflare_image_model'] ?? ($stored['ai.cloudflare.image_model'] ?? config('services.ai.cloudflare.image_model', '@cf/runwayml/stable-diffusion-v1-5-img2img')))), '/'),
            'is_custom' => false,
        ];

        $presets = [];
        foreach ($catalog as $pKey => $meta) {
            if ($pKey === 'openai') {
                $presets[$pKey] = $openai;
                continue;
            }
            if ($pKey === 'cloudflare') {
                $presets[$pKey] = $cloudflare;
                continue;
            }

            $baseKey = "ai.preset.{$pKey}";
            $isSelected = $provider === $pKey;
            $presets[$pKey] = [
                'provider' => $pKey,
                'label' => $meta['label'],
                'base_url' => rtrim(trim((string) (($isSelected ? ($override['base_url'] ?? $override['openai_base_url'] ?? null) : null) ?? ($stored["{$baseKey}.base_url"] ?? $meta['default_base_url']))), '/'),
                'api_key' => trim((string) (($isSelected ? ($override['api_key'] ?? $override['openai_api_key'] ?? null) : null) ?? ($stored["{$baseKey}.api_key"] ?? ''))),
                'text_model' => trim((string) (($isSelected ? ($override['text_model'] ?? $override['openai_text_model'] ?? null) : null) ?? ($stored["{$baseKey}.text_model"] ?? $meta['default_text_model']))),
                'image_model' => trim((string) (($isSelected ? ($override['image_model'] ?? $override['openai_image_model'] ?? null) : null) ?? ($stored["{$baseKey}.image_model"] ?? $meta['default_image_model']))),
                'image_endpoint' => trim((string) (($isSelected ? ($override['image_endpoint'] ?? null) : null) ?? ($stored["{$baseKey}.image_endpoint"] ?? $meta['image_endpoint']))),
                'requires_api_key' => (bool) ($meta['requires_api_key'] ?? false),
                'is_custom' => ! empty($meta['is_custom']),
            ];
        }

        return [
            'provider' => $provider,
            'openai' => $openai,
            'cloudflare' => $cloudflare,
            'presets' => $presets,
            'catalog' => $catalog,
            'active' => $presets[$provider] ?? $openai,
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

        $activeOpenAiCfg = $aiConfig['active'] ?? $aiConfig['openai'];
        $raw = $aiConfig['provider'] === 'cloudflare'
            ? $this->callCloudflareText($aiConfig['cloudflare'], $systemPrompt, $userPrompt)
            : $this->callOpenAiText($activeOpenAiCfg, $systemPrompt, $userPrompt);

        $parsed = $this->extractJsonObject($raw);
        $title = $this->stringifyValue($parsed['title'] ?? $spunTitle);
        if ($platformKey === 'youtube') {
            $title = str_replace(['<', '>'], '', $title);
        }
        $title = $this->trimToLength($title, $titleMaxLen);

        $rawBodyVal = $parsed['caption'] ?? ($parsed['content'] ?? null);
        if ($rawBodyVal !== null) {
            $body = $this->stringifyValue($rawBodyVal, "\n\n");
        } elseif ($parsed !== [] || $this->looksLikeLeakedJson($raw)) {
            $body = $spunBody;
        } else {
            $body = $this->stringifyValue($raw, "\n\n");
        }
        if ($this->looksLikeLeakedJson($body)) {
            $body = $this->cleanLeakedJsonCaption($body, $platformKey, $spunBody);
        }

        $tags = $this->limitHashtags($platformKey, $this->stringifyValue($parsed['hashtags'] ?? $spunTags, ' '));
        if ($this->isDirectFilenamePattern($filenamePrompt, $spunFilenameRule)) {
            $rawFilename = $spunFilenameRule;
        } else {
            $rawFilename = $this->stringifyValue($parsed['filename'] ?? ($spunFilenameRule !== '' ? $spunFilenameRule : ($variables['keyword'] ?? 'post-'.($variables['index'] ?? '1'))), '-');
        }

        $finalCaption = $this->composePlatformCaption($platformKey, $title, $body, $tags);
        $finalCaption = $this->cleanLeakedJsonCaption($finalCaption, $platformKey, $spunBody);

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
            if ($aiConfig['provider'] === 'cloudflare') {
                $cfModelLower = strtolower((string) ($aiConfig['cloudflare']['image_model'] ?? ''));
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

            $activeOpenAiCfg = $aiConfig['active'] ?? $aiConfig['openai'];
            $baseBytes = $aiConfig['provider'] === 'cloudflare'
                ? $this->callCloudflareImage($aiConfig['cloudflare'], $referenceBytes, $fullPrompt, $mode)
                : $this->callOpenAiImage($activeOpenAiCfg, $referenceBytes, $referenceFilename, $fullPrompt);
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
     * Test text generation against the active AI provider and measure response time.
     *
     * @param  array<string, mixed>  $aiConfig
     * @return array{ok: bool, provider: string, model: string, latency_ms: int, preview_text: string, message: string}
     */
    public function testTextGeneration(array $aiConfig, ?string $prompt = null): array
    {
        $started = microtime(true);
        $provider = (string) ($aiConfig['provider'] ?? 'openai');
        $active = $provider === 'cloudflare'
            ? ($aiConfig['cloudflare'] ?? [])
            : ($aiConfig['active'] ?? $aiConfig['openai'] ?? []);
        $model = (string) ($active['text_model'] ?? '');
        $testPrompt = trim((string) $prompt) ?: 'Balas singkat dalam 1 kalimat bahasa Indonesia: Koneksi AI Tebar aktif dan siap membuat caption.';

        $raw = $provider === 'cloudflare'
            ? $this->callCloudflareText($aiConfig['cloudflare'], 'Jawab singkat, jelas, maksimal 2 kalimat.', $testPrompt)
            : $this->callOpenAiText($active, 'Jawab singkat, jelas, maksimal 2 kalimat.', $testPrompt);

        $providerLabel = (string) ($active['label'] ?? self::providerLabel($provider));

        $latency = (int) round((microtime(true) - $started) * 1000);
        $cleanPreview = Str::limit(trim(strip_tags($raw)), 320);

        return [
            'ok' => true,
            'provider' => $providerLabel,
            'model' => $model,
            'latency_ms' => $latency,
            'preview_text' => $cleanPreview,
            'message' => "Tes generate teks berhasil via {$providerLabel} ({$model}, {$latency} ms).",
        ];
    }

    /**
     * Test image generation against the active AI provider and return base64 PNG/JPEG data URL.
     *
     * @param  array<string, mixed>  $aiConfig
     * @return array{ok: bool, provider: string, model: string, latency_ms: int, mime_type: string, image_data_url: string, message: string}
     */
    public function testImageGeneration(array $aiConfig, ?string $prompt = null): array
    {
        $started = microtime(true);
        $provider = (string) ($aiConfig['provider'] ?? 'openai');
        $active = $provider === 'cloudflare'
            ? ($aiConfig['cloudflare'] ?? [])
            : ($aiConfig['active'] ?? $aiConfig['openai'] ?? []);
        $model = trim((string) ($active['image_model'] ?? ''));
        $providerLabel = (string) ($active['label'] ?? self::providerLabel($provider));

        if ($model === '') {
            throw new RuntimeException("Model Gambar belum diisi untuk provider {$providerLabel}.");
        }

        $testPrompt = trim((string) $prompt) ?: 'Modern minimalist studio product photography of a coffee cup on warm oak table, soft morning sunlight, crisp high quality';
        $sampleBytes = $this->buildSamplePngBytes();

        $bytes = $provider === 'cloudflare'
            ? $this->callCloudflareImage($aiConfig['cloudflare'], $sampleBytes, $testPrompt, 'option_b')
            : $this->callOpenAiImage($active, $sampleBytes, 'test-sample.png', $testPrompt, true);

        $latency = (int) round((microtime(true) - $started) * 1000);
        $mime = str_starts_with($bytes, "\xFF\xD8\xFF")
            ? 'image/jpeg'
            : (str_starts_with($bytes, 'RIFF') ? 'image/webp' : 'image/png');

        return [
            'ok' => true,
            'provider' => $providerLabel,
            'model' => $model,
            'latency_ms' => $latency,
            'mime_type' => $mime,
            'image_data_url' => 'data:'.$mime.';base64,'.base64_encode($bytes),
            'message' => "Tes generate gambar berhasil via {$providerLabel} ({$model}, {$latency} ms).",
        ];
    }

    /**
     * Load live available models from the selected AI provider (OpenAI-compatible `/models` or Cloudflare AI models search).
     *
     * @param  array<string, mixed>  $aiConfig
     * @return array{
     *   ok: bool,
     *   provider: string,
     *   count: int,
     *   text_models: array<int, string>,
     *   image_models: array<int, string>,
     *   all_models: array<int, string>,
     *   message: string
     * }
     */
    public function fetchRemoteModels(array $aiConfig): array
    {
        $provider = (string) ($aiConfig['provider'] ?? 'openai');
        $active = $provider === 'cloudflare'
            ? ($aiConfig['cloudflare'] ?? [])
            : ($aiConfig['active'] ?? $aiConfig['openai'] ?? []);
        $providerLabel = (string) ($active['label'] ?? self::providerLabel($provider));

        if ($provider === 'cloudflare') {
            $accountId = trim((string) ($active['account_id'] ?? ''));
            $token = trim((string) ($active['api_token'] ?? ''));
            if ($accountId === '' || $token === '') {
                throw new RuntimeException('Cloudflare Account ID dan API Token wajib diisi untuk memuat daftar model.');
            }

            $res = Http::withHeaders([
                'Authorization' => 'Bearer '.$token,
            ])
                ->timeout(30)
                ->get("https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/models/search", [
                    'per_page' => 100,
                ]);

            if (! $res->successful()) {
                $err = $this->stringifyValue($res->json('errors.0.message') ?? $res->body());
                throw new RuntimeException('Gagal memuat model Cloudflare: '.$err);
            }

            $items = is_array($res->json('result')) ? $res->json('result') : [];
            $textModels = [];
            $imageModels = [];
            $allModels = [];

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $allModels[] = $name;
                $taskName = strtolower((string) ($item['task']['name'] ?? ''));
                if (str_contains($taskName, 'image')) {
                    $imageModels[] = $name;
                } elseif (str_contains($taskName, 'text') || str_contains($taskName, 'chat') || str_contains($taskName, 'translation')) {
                    $textModels[] = $name;
                }
            }

            $allModels = array_values(array_unique($allModels));
            $textModels = array_values(array_unique($textModels !== [] ? $textModels : $allModels));
            $imageModels = array_values(array_unique($imageModels !== [] ? $imageModels : $allModels));
            sort($allModels);
            sort($textModels);
            sort($imageModels);

            return [
                'ok' => true,
                'provider' => $providerLabel,
                'count' => count($allModels),
                'text_models' => $textModels,
                'image_models' => $imageModels,
                'all_models' => $allModels,
                'message' => 'Berhasil memuat '.count($allModels)." model dari {$providerLabel}.",
            ];
        }

        $baseUrl = rtrim(trim((string) ($active['base_url'] ?? '')), '/');
        $apiKey = trim((string) ($active['api_key'] ?? ''));
        $requiresKey = (bool) ($active['requires_api_key'] ?? false);

        if ($baseUrl === '') {
            throw new RuntimeException('Base URL endpoint wajib diisi untuk memuat model.');
        }
        if ($requiresKey && $apiKey === '') {
            throw new RuntimeException("API Key {$providerLabel} wajib diisi sebelum memuat model.");
        }

        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }

        $res = Http::withHeaders($headers)
            ->timeout(30)
            ->get($baseUrl.'/models');

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('error.message') ?? $res->body());
            throw new RuntimeException("Gagal memuat model dari {$providerLabel}: ".$err);
        }

        $json = $res->json();
        $rawList = is_array($json['data'] ?? null)
            ? $json['data']
            : (is_array($json['models'] ?? null)
                ? $json['models']
                : (is_array($json) && array_is_list($json) ? $json : []));

        $allModels = [];
        foreach ($rawList as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $allModels[] = trim($entry);
            } elseif (is_array($entry)) {
                $id = trim((string) ($entry['id'] ?? $entry['name'] ?? $entry['model'] ?? ''));
                if ($id !== '') {
                    $allModels[] = $id;
                }
            }
        }

        $allModels = array_values(array_unique($allModels));
        natcasesort($allModels);
        $allModels = array_values($allModels);

        $textModels = [];
        $imageModels = [];

        foreach ($allModels as $id) {
            $lower = strtolower($id);
            $isImage = (bool) preg_match('/(image|flux|dall-e|imagen|sdxl|stable-diffusion|img2img|inpaint|kolors|recraft|ideogram|midjourney|grok-2-image|aurora|seedream|kling|cogview|wanx)/i', $lower);
            $isNonChat = (bool) preg_match('/(embed|embedding|whisper|tts|audio|moderation|rerank|bge-|e5-)/i', $lower);

            if ($isImage) {
                $imageModels[] = $id;
            }
            if (! $isNonChat && (! $isImage || str_contains($lower, 'gemini'))) {
                $textModels[] = $id;
            }
        }

        if ($textModels === []) {
            $textModels = $allModels;
        }

        return [
            'ok' => true,
            'provider' => $providerLabel,
            'count' => count($allModels),
            'text_models' => array_values($textModels),
            'image_models' => array_values($imageModels),
            'all_models' => $allModels,
            'message' => 'Berhasil memuat '.count($allModels)." model dari {$providerLabel}.",
        ];
    }

    private function buildSamplePngBytes(): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(256, 256);
            $bg = imagecolorallocate($im, 241, 245, 249);
            $accent = imagecolorallocate($im, 29, 78, 216);
            imagefill($im, 0, 0, $bg);
            imagefilledrectangle($im, 48, 48, 208, 208, $accent);
            ob_start();
            imagepng($im);
            $bytes = (string) ob_get_clean();
            imagedestroy($im);
            if ($bytes !== '') {
                return $bytes;
            }
        }

        // Valid 1x1 PNG fallback when GD is unavailable
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function callOpenAiText(array $cfg, string $systemPrompt, string $userPrompt): string
    {
        $requiresKey = (bool) ($cfg['requires_api_key'] ?? true);
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $baseUrl = rtrim(trim((string) ($cfg['base_url'] ?? '')), '/');

        if ($baseUrl === '') {
            throw new RuntimeException('Base URL AI provider belum diisi.');
        }
        if ($requiresKey && $apiKey === '') {
            throw new RuntimeException('API Key '.($cfg['label'] ?? 'AI Provider').' belum diisi.');
        }

        $headers = ['Content-Type' => 'application/json'];
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }

        $res = Http::withHeaders($headers)
            ->timeout(45)
            ->post($baseUrl.'/chat/completions', [
                'model' => ($cfg['text_model'] ?? '') ?: 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
                'temperature' => 0.7,
            ]);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('error.message') ?? $res->body());
            throw new RuntimeException('Error AI Text ('.($cfg['label'] ?? 'OpenAI').'): '.$err);
        }

        $content = $res->json('choices.0.message.content');

        return $this->normalizeRawAiResponse($content);
    }

    /**
     * Generate or edit image via OpenAI-compatible `/images/edits` or `/images/generations`.
     *
     * @param  array<string, mixed>  $cfg
     */
    private function callOpenAiImage(array $cfg, string $referenceBytes, string $referenceFilename, string $prompt, bool $preferGenerations = false): string
    {
        $requiresKey = (bool) ($cfg['requires_api_key'] ?? true);
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $baseUrl = rtrim(trim((string) ($cfg['base_url'] ?? '')), '/');
        $model = trim((string) ($cfg['image_model'] ?? '')) ?: 'gpt-image-1';
        $endpointMode = strtolower(trim((string) ($cfg['image_endpoint'] ?? 'auto')));

        if ($baseUrl === '') {
            throw new RuntimeException('Base URL AI provider belum diisi.');
        }
        if ($requiresKey && $apiKey === '') {
            throw new RuntimeException('API Key '.($cfg['label'] ?? 'AI Provider').' belum diisi.');
        }

        $headers = $apiKey !== '' ? ['Authorization' => 'Bearer '.$apiKey] : [];

        $shouldUseGenerations = $endpointMode === 'generations'
            || ($endpointMode === 'auto' && ($preferGenerations || str_contains(strtolower($model), 'dall-e-3') || str_contains(strtolower($model), 'flux')));

        if (! $shouldUseGenerations && $referenceBytes !== '') {
            $editRes = Http::withHeaders($headers)
                ->timeout(90)
                ->attach('image', $referenceBytes, $referenceFilename ?: 'reference.png')
                ->post($baseUrl.'/images/edits', [
                    'model' => $model,
                    'prompt' => $prompt,
                    'n' => 1,
                ]);

            if ($editRes->successful()) {
                return $this->extractImageBytesFromOpenAiResponse($editRes);
            }

            if ($endpointMode === 'edits' || ! in_array($editRes->status(), [400, 404, 405, 415, 422], true)) {
                $err = $this->stringifyValue($editRes->json('error.message') ?? $editRes->body());
                throw new RuntimeException('Error AI Image ('.($cfg['label'] ?? 'OpenAI').'): '.$err);
            }
        }

        $genRes = Http::withHeaders(array_merge($headers, ['Content-Type' => 'application/json']))
            ->timeout(90)
            ->post($baseUrl.'/images/generations', [
                'model' => $model,
                'prompt' => $prompt,
                'n' => 1,
            ]);

        if (! $genRes->successful()) {
            $err = $this->stringifyValue($genRes->json('error.message') ?? $genRes->body());
            throw new RuntimeException('Error AI Image ('.($cfg['label'] ?? 'OpenAI').'): '.$err);
        }

        return $this->extractImageBytesFromOpenAiResponse($genRes);
    }

    private function extractImageBytesFromOpenAiResponse(\Illuminate\Http\Client\Response $res): string
    {
        $b64 = $res->json('data.0.b64_json') ?? $res->json('data.0.image_base64') ?? $res->json('b64_json');
        if (is_string($b64) && $b64 !== '') {
            if (str_contains($b64, ',')) {
                $b64 = (string) preg_replace('#^data:image/[^;]+;base64,#i', '', $b64);
            }
            $decoded = base64_decode($b64, true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        $url = $res->json('data.0.url') ?? $res->json('url');
        if (is_string($url) && $url !== '') {
            $dl = Http::timeout(45)->get($url);
            if ($dl->successful()) {
                return $dl->body();
            }
        }

        throw new RuntimeException('Respon gambar dari provider AI tidak berisi data/URL gambar.');
    }

    /**
     * @param  array<string, string>  $cfg
     */
    private function callCloudflareText(array $cfg, string $systemPrompt, string $userPrompt): string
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
                'max_tokens' => 1400,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ]);

        if (! $res->successful()) {
            $err = $this->stringifyValue($res->json('errors.0.message') ?? $res->body());
            throw new RuntimeException('Error AI Text (Cloudflare): '.$err);
        }

        $respVal = $res->json('result.response') ?? $res->json('result.choices.0.message.content');

        return $this->normalizeRawAiResponse($respVal);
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

    public function looksLikeLeakedJson(string $text): bool
    {
        return (bool) preg_match('/\{\s*"(?:title|caption|content|hashtags|filename)"\s*:/i', $text);
    }

    /**
     * Clean any caption that accidentally received raw/truncated AI JSON payloads.
     */
    public function cleanLeakedJsonCaption(string $text, string $platform = 'instagram', string $fallback = ''): string
    {
        if (! $this->looksLikeLeakedJson($text)) {
            return $text;
        }

        if (preg_match('/\{\s*"(?:title|caption|content|hashtags|filename)"\s*:[\s\S]*/i', $text, $match, PREG_OFFSET_CAPTURE)) {
            $jsonFragment = (string) $match[0][0];
            $prefix = trim(substr($text, 0, (int) $match[0][1]));
            $parsed = $this->extractJsonObject($jsonFragment);

            if ($parsed !== []) {
                $title = $this->stringifyValue($parsed['title'] ?? $prefix);
                $body = $this->stringifyValue($parsed['caption'] ?? ($parsed['content'] ?? ''), "\n\n");
                $tags = $this->limitHashtags($platform, $this->stringifyValue($parsed['hashtags'] ?? '', ' '));

                if ($tags !== '' && $body !== '') {
                    $normBody = preg_replace('/\s+/', ' ', mb_strtolower($body));
                    $normTags = preg_replace('/\s+/', ' ', mb_strtolower($tags));
                    if ($normTags !== '' && str_contains((string) $normBody, (string) $normTags)) {
                        $tags = '';
                    }
                }

                $composed = $this->composePlatformCaption($platform, $title, $body, $tags);
                if ($composed !== '' && ! $this->looksLikeLeakedJson($composed)) {
                    return $composed;
                }
            }
        }

        $cleanFallback = trim($fallback);
        if ($cleanFallback !== '' && ! $this->looksLikeLeakedJson($cleanFallback)) {
            return $cleanFallback;
        }

        return trim((string) preg_replace('/\{\s*"(?:title|caption|content|hashtags|filename)"\s*:[\s\S]*$/i', '', $text));
    }

    /**
     * Parse AI JSON object even when string literals contain unescaped newlines or the JSON was truncated.
     *
     * @return array<string, mixed>
     */
    private function extractJsonObject(string $raw): array
    {
        $clean = trim($raw);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $clean, $fenceMatch)) {
            $clean = trim($fenceMatch[1]);
        }

        $startPos = strpos($clean, '{');
        if ($startPos === false) {
            return [];
        }
        $slice = substr($clean, $startPos);

        // 1. Direct decode when valid complete JSON
        if (preg_match('/\{[\s\S]*\}/', $slice, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        // 2. Escape literal newlines/control chars inside JSON strings and auto-close truncated JSON
        $repaired = $this->repairJsonStringAndTruncation($slice);
        $decodedRepaired = json_decode($repaired, true);
        if (is_array($decodedRepaired)) {
            return $decodedRepaired;
        }

        // 3. Fault-tolerant regex extraction for partial JSON fields
        $fields = [];
        foreach (['title', 'caption', 'content', 'hashtags', 'filename'] as $key) {
            if (preg_match('/"'.$key.'"\s*:\s*"((?:[^"\\\\]|\\\\.)*)(?:"|$)/s', $slice, $fm)) {
                $val = str_replace(
                    ['\\n', '\\r', '\\t', '\\"', '\\\\'],
                    ["\n", "\r", "\t", '"', '\\'],
                    $fm[1]
                );
                // If truncated right at the end before closing quote on a non-final key check is unnecessary, clean trailing control junk
                $fields[$key] = trim($val);
            }
        }

        return $fields;
    }

    private function repairJsonStringAndTruncation(string $json): string
    {
        $len = strlen($json);
        $out = '';
        $inString = false;
        $escaped = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $json[$i];
            if ($inString) {
                if ($escaped) {
                    $out .= $ch;
                    $escaped = false;
                    continue;
                }
                if ($ch === '\\') {
                    $out .= $ch;
                    $escaped = true;
                    continue;
                }
                if ($ch === '"') {
                    $out .= $ch;
                    $inString = false;
                    continue;
                }
                if ($ch === "\n") {
                    $out .= '\\n';
                    continue;
                }
                if ($ch === "\r") {
                    continue;
                }
                if ($ch === "\t") {
                    $out .= '\\t';
                    continue;
                }
                if (ord($ch) < 32) {
                    continue;
                }
                $out .= $ch;
                continue;
            }

            if ($ch === '"') {
                $inString = true;
            }
            $out .= $ch;
        }

        if ($inString) {
            if ($escaped) {
                $out .= '\\';
            }
            $out .= '"';
        }

        $trimmed = rtrim($out);
        if (str_ends_with($trimmed, ',')) {
            $trimmed = substr($trimmed, 0, -1);
        } elseif (preg_match('/:\s*$/', $trimmed)) {
            $trimmed .= '""';
        }

        if (! str_ends_with($trimmed, '}')) {
            $trimmed .= '}';
        }

        return $trimmed;
    }
}
