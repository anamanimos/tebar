<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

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

        $openai = [
            'base_url' => rtrim(trim((string) ($override['openai_base_url'] ?? ($stored['ai.openai.base_url'] ?? config('services.ai.openai.base_url', 'https://api.openai.com/v1')))), '/'),
            'api_key' => trim((string) ($override['openai_api_key'] ?? ($stored['ai.openai.api_key'] ?? config('services.ai.openai.api_key', '')))),
            'text_model' => trim((string) ($override['openai_text_model'] ?? ($stored['ai.openai.text_model'] ?? config('services.ai.openai.text_model', 'gpt-4o-mini')))),
            'image_model' => trim((string) ($override['openai_image_model'] ?? ($stored['ai.openai.image_model'] ?? config('services.ai.openai.image_model', 'gpt-image-1')))),
        ];

        $cloudflare = [
            'account_id' => trim((string) ($override['cloudflare_account_id'] ?? ($stored['ai.cloudflare.account_id'] ?? config('services.ai.cloudflare.account_id', '')))),
            'api_token' => trim((string) ($override['cloudflare_api_token'] ?? ($stored['ai.cloudflare.api_token'] ?? config('services.ai.cloudflare.api_token', '')))),
            'text_model' => ltrim(trim((string) ($override['cloudflare_text_model'] ?? ($stored['ai.cloudflare.text_model'] ?? config('services.ai.cloudflare.text_model', '@cf/meta/llama-3.3-70b-instruct-fp8-fast')))), '/'),
            'image_model' => ltrim(trim((string) ($override['cloudflare_image_model'] ?? ($stored['ai.cloudflare.image_model'] ?? config('services.ai.cloudflare.image_model', '@cf/runwayml/stable-diffusion-v1-5-img2img')))), '/'),
        ];

        return [
            'provider' => $provider,
            'openai' => $openai,
            'cloudflare' => $cloudflare,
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

        $raw = $aiConfig['provider'] === 'cloudflare'
            ? $this->callCloudflareText($aiConfig['cloudflare'], $systemPrompt, $userPrompt)
            : $this->callOpenAiText($aiConfig['openai'], $systemPrompt, $userPrompt);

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

            $baseBytes = $aiConfig['provider'] === 'cloudflare'
                ? $this->callCloudflareImage($aiConfig['cloudflare'], $referenceBytes, $fullPrompt, $mode)
                : $this->callOpenAiImageEdit($aiConfig['openai'], $referenceBytes, $referenceFilename, $fullPrompt);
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
     * Generate a plain chat reply using configured AI provider (OpenAI-compatible or Cloudflare).
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{reply: string, model: string}
     */
    public function generateChatReply(
        string $systemPrompt,
        string $userPrompt,
        ?string $modelOverride = null,
        ?int $userId = null,
        array $history = []
    ): array {
        $cfg = $this->resolveConfig($userId !== null ? ['user_id' => $userId] : []);
        $provider = $cfg['provider'];

        if ($provider === 'cloudflare') {
            $cf = $cfg['cloudflare'];
            if ($modelOverride !== null && trim($modelOverride) !== '') {
                $cf['text_model'] = ltrim(trim($modelOverride), '/');
            }
            $reply = trim($this->callCloudflareText($cf, $systemPrompt, $userPrompt, $history));

            return [
                'reply' => $reply,
                'model' => (string) ($cf['text_model'] ?: '@cf/meta/llama-3.3-70b-instruct-fp8-fast'),
            ];
        }

        $oa = $cfg['openai'];
        if ($modelOverride !== null && trim($modelOverride) !== '') {
            $oa['text_model'] = trim($modelOverride);
        }
        $reply = trim($this->callOpenAiText($oa, $systemPrompt, $userPrompt, $history));

        return [
            'reply' => $reply,
            'model' => (string) ($oa['text_model'] ?: 'gpt-4o-mini'),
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
