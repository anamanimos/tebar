<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkspaceBusinessProfile;
use Illuminate\Support\Str;
use RuntimeException;

class WorkspaceGrowthAdvisorService
{
    public function __construct(
        private readonly BulkAiService $aiService,
    ) {}

    public function getProfile(?string $workspaceId): ?WorkspaceBusinessProfile
    {
        $ws = trim((string) $workspaceId);
        if ($ws === '' || ! WorkspaceBusinessProfile::tableReady()) {
            return null;
        }

        return WorkspaceBusinessProfile::query()->where('workspace_id', $ws)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveProfile(?User $user, string $workspaceId, array $data): WorkspaceBusinessProfile
    {
        $ws = trim($workspaceId);
        if ($ws === '') {
            throw new RuntimeException('Pilih workspace terlebih dahulu sebelum menyimpan detail bisnis.');
        }

        return WorkspaceBusinessProfile::query()->updateOrCreate(
            ['workspace_id' => $ws],
            [
                'user_id' => $user?->id,
                'business_name' => trim((string) ($data['business_name'] ?? '')) ?: null,
                'industry' => trim((string) ($data['industry'] ?? '')) ?: null,
                'business_description' => trim((string) ($data['business_description'] ?? '')) ?: null,
                'ideal_audience' => trim((string) ($data['ideal_audience'] ?? '')) ?: null,
                'avoid_audience' => trim((string) ($data['avoid_audience'] ?? '')) ?: null,
                'target_locations' => trim((string) ($data['target_locations'] ?? '')) ?: null,
                'brand_tone' => trim((string) ($data['brand_tone'] ?? '')) ?: null,
            ]
        );
    }

    /**
     * Generate AI keyword, source, action (follow/like), and relevance filter suggestions for a Workspace profile.
     *
     * @return array{summary: string, ai_filter_prompt: string, blacklist_keywords: array<int, string>, suggestions: array<int, array<string, mixed>>}
     */
    public function generateSuggestions(WorkspaceBusinessProfile $profile, ?int $userId = null): array
    {
        $keywordSources = ['search_users', 'hashtag_recent', 'hashtag_top', 'media_search'];
        $uid = $userId ?? $profile->user_id;

        $systemPrompt = implode("\n", [
            'Kamu adalah ahli riset prospek Instagram (B2B/B2C). Tugasmu menentukan KATA KUNCI PENCARIAN AKUN CALON PEMBELI di Instagram (bukan kata kunci produk si penjual!).',
            'ATURAN WAJIB:',
            '1. keyword WAJIB menggambarkan NAMA/IDENTITAS/ORGANISASI/KOMUNITAS/KEGIATAN si CALON PEMBELI (berdasarkan Target Audiens Ideal & Lokasi Fokus), DILARANG KERAS memakai kata produk atau usaha milik sendiri (seperti nama produk, "jual", "toko", "konveksi", "vendor", "pembelian", "jasa") karena itu justru menjaring KOMPETITOR di Instagram!',
            '2. source HANYA boleh salah satu dari 4 sumber berbasis keyword ini: search_users, hashtag_recent, hashtag_top, media_search. JANGAN gunakan location_top, post_likers, atau user_following.',
            '3. Format per source:',
            '   - search_users: kata/frasa nama akun target/lembaga/komunitas + kota (contoh: "sman malang", "osis sma", "smkn malang", "bem malang", "event organizer malang", "komunitas malang").',
            '   - hashtag_recent / hashtag_top: WAJIB 1 kata hashtag tanpa spasi & tanpa simbol # tentang komunitas/acara calon pembeli (contoh: "osissma", "eventmalang", "acarakampus", "pramukamalang", "lombasma").',
            '   - media_search: frasa aktivitas/event calon pembeli di postingan (contoh: "pentas seni sma", "panitia acara", "gathering perusahaan").',
            '4. Contoh SALAH vs BENAR (misal bisnis Konveksi Seragam dengan target Sekolah & Panitia Event):',
            '   - SALAH (JANGAN DITIRU): "seragam sekolah", "seragam kerja", "pembelian seragam", "konveksi baju", "event organizer" sebagai hashtag ber-spasi.',
            '   - BENAR (TIRU POLA INI): "sman malang" (search_users), "osis sma malang" (search_users), "osismalang" (hashtag_recent), "eventmalang" (hashtag_top), "acarakampus" (hashtag_recent), "panitia event" (media_search).',
            '5. Output WAJIB berupa JSON valid SAJA tanpa markdown ``` dan tanpa teks lain:',
            '{"summary":"string singkat strategi","ai_filter_prompt":"kriteria akun calon pembeli relevan vs akun penjual/kompetitor yang harus ditolak","blacklist_keywords":["kata1","kata2"],"suggestions":[{"keyword":"kata kunci target","source":"search_users|hashtag_recent|hashtag_top|media_search","recommended_action":"follow|like|follow_and_like","rationale":"alasan singkat max 10 kata"}]}',
            'Hasilkan 6 saran paling akurat dan relevan untuk menemukan akun calon pembeli di Instagram.',
        ]);

        $userPrompt = implode("\n", array_filter([
            'Nama Bisnis Penjual: '.($profile->business_name ?: '-'),
            'Industri Penjual (HINDARI dicari sebagai keyword!): '.($profile->industry ?: '-'),
            'Deskripsi Produk Penjual: '.Str::limit((string) ($profile->business_description ?: '-'), 650),
            'Target Audiens Ideal (INI YANG DICARI AKUNNYA): '.($profile->ideal_audience ?: '-'),
            'Yang Harus Dihindari (Kompetitor/Spam): '.($profile->avoid_audience ?: '-'),
            'Lokasi Fokus: '.($profile->target_locations ?: '(Deteksi kota/wilayah bila ada di Nama Bisnis, jika tidak ada fokus Indonesia)'),
            'Gaya Bahasa Brand: '.($profile->brand_tone ?: 'Ramah & profesional'),
        ]));

        $aiOut = $this->aiService->executeTextWithFallback(
            $systemPrompt,
            $userPrompt,
            null,
            $uid,
            [],
            ['max_tokens' => 1800]
        );

        $decoded = $this->extractJsonObject((string) ($aiOut['text'] ?? ''));
        if (! is_array($decoded)) {
            $decoded = $this->recoverTruncatedSuggestionsJson((string) ($aiOut['text'] ?? ''));
        }
        if (! is_array($decoded)) {
            throw new RuntimeException('Respons AI tidak berbentuk JSON yang valid. Coba ulangi.');
        }

        $blacklist = [];
        foreach ((array) ($decoded['blacklist_keywords'] ?? []) as $word) {
            $clean = trim((string) $word);
            if ($clean !== '') {
                $blacklist[] = mb_strtolower($clean);
            }
        }
        $blacklist = array_values(array_unique(array_slice($blacklist, 0, 25)));

        $forbiddenTerms = $this->extractSellerForbiddenTerms($profile, $blacklist);

        $allParsed = [];
        $cleanFiltered = [];
        $seen = [];

        foreach ((array) ($decoded['suggestions'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $kw = ltrim(trim((string) ($item['keyword'] ?? '')), '#@ ');
            $src = trim((string) ($item['source'] ?? 'search_users'));
            if (! in_array($src, $keywordSources, true)) {
                $src = str_contains($kw, ' ') ? 'search_users' : 'hashtag_recent';
            }
            if ($kw === '') {
                continue;
            }

            // Instagram hashtags cannot contain spaces or punctuation
            if (in_array($src, ['hashtag_recent', 'hashtag_top'], true)) {
                $kw = preg_replace('/[^a-zA-Z0-9_]+/u', '', mb_strtolower($kw)) ?? '';
                if ($kw === '') {
                    continue;
                }
            }

            $dedupKey = mb_strtolower($kw).'|'.$src;
            if (isset($seen[$dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;

            $action = trim((string) ($item['recommended_action'] ?? 'follow_and_like'));
            if (! in_array($action, ['follow', 'like', 'follow_and_like'], true)) {
                $action = 'follow_and_like';
            }

            $entry = [
                'keyword' => Str::limit($kw, 120, ''),
                'source' => $src,
                'recommended_action' => $action,
                'rationale' => Str::limit(trim((string) ($item['rationale'] ?? 'Target potensial sesuai profil bisnis')), 180, ''),
            ];
            $allParsed[] = $entry;

            $lowerKw = mb_strtolower($kw);
            $hitsForbidden = false;
            foreach ($forbiddenTerms as $badTerm) {
                if ($badTerm !== '' && mb_stripos($lowerKw, $badTerm) !== false) {
                    $hitsForbidden = true;
                    break;
                }
            }
            if (! $hitsForbidden) {
                $cleanFiltered[] = $entry;
            }
        }

        $suggestions = $cleanFiltered !== [] ? $cleanFiltered : $allParsed;

        if ($suggestions === []) {
            throw new RuntimeException('AI tidak mengembalikan daftar kata kunci yang valid.');
        }

        $summary = trim((string) ($decoded['summary'] ?? 'Fokus menyasar akun prospek langsung (bukan kompetitor) melalui kombinasi Auto-Like & Auto-Follow bertahap.'));
        $filterPrompt = trim((string) ($decoded['ai_filter_prompt'] ?? $profile->buildDefaultRelevancePrompt()));

        $profile->update([
            'suggested_keywords' => $suggestions,
            'ai_strategy_summary' => $summary,
            'ai_analyzed_at' => now(),
        ]);

        return [
            'summary' => $summary,
            'ai_filter_prompt' => $filterPrompt,
            'blacklist_keywords' => $blacklist,
            'suggestions' => $suggestions,
        ];
    }

    /**
     * Build terms belonging to the seller/competitors that should NOT be used as buyer-discovery keywords.
     *
     * @param  array<int, string>  $aiBlacklist
     * @return array<int, string>
     */
    private function extractSellerForbiddenTerms(WorkspaceBusinessProfile $profile, array $aiBlacklist = []): array
    {
        $audienceAndLoc = mb_strtolower(trim(($profile->ideal_audience ?? '').' '.($profile->target_locations ?? '')));
        $genericSellerVerbs = ['pembelian', 'beli ', 'jual', 'toko ', 'konveksi', 'vendor', 'grosir', 'reseller', 'makelar'];

        $rawAvoid = array_merge(
            preg_split('/[\s,;|\/]+/u', mb_strtolower((string) ($profile->avoid_audience ?? ''))) ?: [],
            preg_split('/[\s,;|\/]+/u', mb_strtolower((string) ($profile->industry ?? ''))) ?: [],
            $aiBlacklist
        );

        $terms = $genericSellerVerbs;
        foreach ($rawAvoid as $tok) {
            $t = trim((string) $tok);
            if (mb_strlen($t) < 4) {
                continue;
            }
            if (in_array($t, ['yang', 'dan', 'atau', 'untuk', 'dengan', 'sesama', 'lain', 'custom'], true)) {
                continue;
            }
            // Don't block a term if user explicitly named it in ideal_audience / target_locations
            if ($audienceAndLoc !== '' && mb_stripos($audienceAndLoc, $t) !== false) {
                continue;
            }
            $terms[] = $t;
        }

        return array_values(array_unique($terms));
    }

    /**
     * Evaluate discovered Instagram candidates with Layer 1/2 fast heuristics + Layer 3 AI batch classifier.
     *
     * @param  array<int, array<string, mixed>>  $candidates  Each has `ig_user_id`, `username`, optional `full_name`, `biography`, `follower_count`, `is_private`, `caption`
     * @param  array<string, mixed>  $opts  `blacklist_keywords`, `skip_private`, `min_followers`, `max_followers`, `min_score`, `ai_enabled`, `strict_ai`
     * @return array<int, array<string, mixed>>
     */
    public function evaluateCandidates(
        array $candidates,
        string $criteriaPrompt,
        ?int $userId = null,
        array $opts = []
    ): array {
        $blacklist = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            (array) ($opts['blacklist_keywords'] ?? [])
        )));
        $skipPrivate = (bool) ($opts['skip_private'] ?? true);
        $minFollowers = isset($opts['min_followers']) && $opts['min_followers'] !== null && $opts['min_followers'] !== ''
            ? max(0, (int) $opts['min_followers'])
            : null;
        $maxFollowers = isset($opts['max_followers']) && $opts['max_followers'] !== null && $opts['max_followers'] !== ''
            ? max(0, (int) $opts['max_followers'])
            : null;
        $minScore = max(1, min(100, (int) ($opts['min_score'] ?? 70)));
        $aiEnabled = (bool) ($opts['ai_enabled'] ?? true);
        $strictAi = (bool) ($opts['strict_ai'] ?? false);

        $results = [];
        $forAi = [];

        foreach ($candidates as $idx => $c) {
            if (! is_array($c)) {
                continue;
            }
            $key = (string) ($c['ig_user_id'] ?? $c['id'] ?? $c['username'] ?? $idx);
            $isPrivate = ! empty($c['is_private']);
            $followers = isset($c['follower_count']) && is_numeric($c['follower_count']) ? (int) $c['follower_count'] : null;
            $haystack = mb_strtolower(trim(implode(' ', array_filter([
                (string) ($c['username'] ?? ''),
                (string) ($c['full_name'] ?? ''),
                (string) ($c['biography'] ?? ''),
                (string) ($c['caption'] ?? ''),
            ]))));

            $fastReject = null;
            if ($skipPrivate && $isPrivate) {
                $fastReject = 'Akun private (tidak bisa auto-like publik)';
            } elseif ($minFollowers !== null && $followers !== null && $followers < $minFollowers) {
                $fastReject = "Followers ({$followers}) di bawah minimum ({$minFollowers})";
            } elseif ($maxFollowers !== null && $followers !== null && $followers > $maxFollowers) {
                $fastReject = "Followers ({$followers}) melebihi batas ({$maxFollowers})";
            } else {
                foreach ($blacklist as $bad) {
                    if ($bad !== '' && mb_stripos($haystack, $bad) !== false) {
                        $fastReject = "Cocok kata blacklist: \"{$bad}\"";
                        break;
                    }
                }
            }

            if ($fastReject !== null) {
                $c['ai_relevant'] = false;
                $c['ai_score'] = 0;
                $c['ai_reason'] = Str::limit($fastReject, 240, '');
                $results[$key] = $c;
                continue;
            }

            if (! $aiEnabled || trim($criteriaPrompt) === '') {
                $c['ai_relevant'] = true;
                $c['ai_score'] = 100;
                $c['ai_reason'] = 'Lolos filter cepat (tanpa AI)';
                $results[$key] = $c;
                continue;
            }

            $c['_eval_key'] = $key;
            $forAi[] = $c;
        }

        if ($forAi !== []) {
            foreach (array_chunk($forAi, 12) as $batch) {
                $aiMap = $this->scoreBatchWithAi($batch, $criteriaPrompt, $userId, $strictAi);
                foreach ($batch as $item) {
                    $k = (string) $item['_eval_key'];
                    unset($item['_eval_key']);
                    $verdict = $aiMap[$k] ?? null;

                    if (is_array($verdict)) {
                        $score = max(0, min(100, (int) ($verdict['score'] ?? ($verdict['relevant'] ? 80 : 20))));
                        $relevant = (bool) ($verdict['relevant'] ?? ($score >= $minScore)) && $score >= $minScore;
                        $item['ai_relevant'] = $relevant;
                        $item['ai_score'] = $score;
                        $item['ai_reason'] = Str::limit(trim((string) ($verdict['reason'] ?? ($relevant ? 'Relevan oleh AI' : 'Tidak relevan menurut AI'))), 240, '');
                    } else {
                        $item['ai_relevant'] = false;
                        $item['ai_score'] = 0;
                        $item['ai_reason'] = 'AI tidak memberi skor valid';
                    }
                    $results[$k] = $item;
                }
            }
        }

        return array_values($results);
    }

    /**
     * @param  array<int, array<string, mixed>>  $batch
     * @return array<string, array{relevant: bool, score: int, reason: string}>
     */
    private function scoreBatchWithAi(array $batch, string $criteriaPrompt, ?int $userId, bool $strictAi): array
    {
        $payload = array_map(fn (array $c) => [
            'id' => (string) $c['_eval_key'],
            'username' => (string) ($c['username'] ?? ''),
            'full_name' => Str::limit((string) ($c['full_name'] ?? ''), 80, ''),
            'bio' => Str::limit((string) ($c['biography'] ?? ''), 220, ''),
            'caption' => Str::limit((string) ($c['caption'] ?? ''), 180, ''),
            'followers' => $c['follower_count'] ?? null,
        ], $batch);

        $systemPrompt = implode("\n", [
            'Kamu adalah filter kualifikasi prospek Instagram. Tugasmu menilai apakah tiap kandidat akun Instagram benar-benar cocok dengan kriteria bisnis user (bukan kompetitor, bukan spam, bukan akun nyasar).',
            'Jawab HANYA dalam format JSON valid persis seperti ini:',
            '{"results":[{"id":"id_kandidat","relevant":true,"score":85,"reason":"alasan singkat max 12 kata"}]}',
            'Nilai score 0-100: >=70 artinya cocok, <70 artinya tidak cocok.',
        ]);

        $userPrompt = "KRITERIA TARGET:\n{$criteriaPrompt}\n\nDAFTAR KANDIDAT JSON:\n".json_encode($payload, JSON_UNESCAPED_UNICODE);

        try {
            $res = $this->aiService->executeTextWithFallback($systemPrompt, $userPrompt, null, $userId, [], ['max_tokens' => 1500]);
            $decoded = $this->extractJsonObject((string) ($res['text'] ?? ''));
            $rows = is_array($decoded['results'] ?? null) ? $decoded['results'] : (is_array($decoded) && array_is_list($decoded) ? $decoded : []);

            $map = [];
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['id'])) {
                    continue;
                }
                $id = (string) $row['id'];
                $map[$id] = [
                    'relevant' => (bool) ($row['relevant'] ?? false),
                    'score' => (int) ($row['score'] ?? 0),
                    'reason' => trim((string) ($row['reason'] ?? '')),
                ];
            }

            if ($map === [] && $strictAi) {
                throw new RuntimeException('AI mengembalikan format penilaian kosong.');
            }

            return $map;
        } catch (RuntimeException $e) {
            if ($strictAi) {
                throw $e;
            }

            return [];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractJsonObject(string $raw): ?array
    {
        $clean = trim($raw);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $clean, $m)) {
            $clean = trim($m[1]);
        }

        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $firstBrace = strpos($clean, '{');
        $lastBrace = strrpos($clean, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice = substr($clean, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * Fallback parser if a provider truncates trailing JSON mid-array in `suggestions`.
     *
     * @return array<string, mixed>|null
     */
    private function recoverTruncatedSuggestionsJson(string $raw): ?array
    {
        $pos = strpos($raw, '"suggestions"');
        if ($pos === false) {
            return null;
        }

        $tail = substr($raw, $pos);
        if (! preg_match_all('/\{[^{}]*"keyword"\s*:\s*"[^"]+"[^{}]*\}/u', $tail, $matches) || empty($matches[0])) {
            return null;
        }

        $suggestions = [];
        foreach ($matches[0] as $objStr) {
            $decodedObj = json_decode($objStr, true);
            if (is_array($decodedObj) && ! empty($decodedObj['keyword'])) {
                $suggestions[] = $decodedObj;
            }
        }

        if ($suggestions === []) {
            return null;
        }

        $summary = null;
        if (preg_match('/"summary"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $raw, $mSum)) {
            $summary = json_decode('"'.$mSum[1].'"');
        }
        $filterPrompt = null;
        if (preg_match('/"ai_filter_prompt"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $raw, $mFp)) {
            $filterPrompt = json_decode('"'.$mFp[1].'"');
        }

        return [
            'summary' => is_string($summary) ? $summary : null,
            'ai_filter_prompt' => is_string($filterPrompt) ? $filterPrompt : null,
            'blacklist_keywords' => [],
            'suggestions' => $suggestions,
        ];
    }
}
