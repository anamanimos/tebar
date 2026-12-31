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
        $allowedSources = array_keys(IgDmAutomationService::TARGET_SEARCH_SOURCES);
        $uid = $userId ?? $profile->user_id;

        $systemPrompt = implode("\n", [
            'Kamu adalah konsultan growth Instagram B2B/B2C yang fokus pada keamanan akun dan akurasi prospek.',
            'Output WAJIB berupa JSON valid saja tanpa markdown ``` dan tanpa teks pengantar/penutup.',
            'Skema JSON persis: {"summary":"string singkat 1 kalimat","ai_filter_prompt":"kriteria singkat akun relevan vs ditolak","blacklist_keywords":["kata1","kata2"],"suggestions":[{"keyword":"tanpa simbol # jika bukan hashtag","source":"salah satu dari: '.implode(', ', $allowedSources).'","recommended_action":"follow|like|follow_and_like","rationale":"alasan singkat max 10 kata"}]}',
            'Hasilkan 5 sampai 6 saran keyword konkret Indonesia/lokal yang menyasar calon pembeli (bukan kompetitor).',
        ]);

        $userPrompt = implode("\n", array_filter([
            'Nama Bisnis: '.($profile->business_name ?: '-'),
            'Industri: '.($profile->industry ?: '-'),
            'Deskripsi Produk/Jasa: '.Str::limit((string) ($profile->business_description ?: '-'), 700),
            'Target Audiens Ideal: '.($profile->ideal_audience ?: '-'),
            'Yang Harus Dihindari (Kompetitor/Spam): '.($profile->avoid_audience ?: '-'),
            'Lokasi Fokus: '.($profile->target_locations ?: 'Indonesia'),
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

        $suggestions = [];
        foreach ((array) ($decoded['suggestions'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $kw = ltrim(trim((string) ($item['keyword'] ?? '')), '#@ ');
            $src = trim((string) ($item['source'] ?? 'hashtag_recent'));
            if (! in_array($src, $allowedSources, true)) {
                $src = 'hashtag_recent';
            }
            if ($kw === '') {
                continue;
            }
            $action = trim((string) ($item['recommended_action'] ?? 'follow_and_like'));
            if (! in_array($action, ['follow', 'like', 'follow_and_like'], true)) {
                $action = 'follow_and_like';
            }
            $suggestions[] = [
                'keyword' => Str::limit($kw, 120, ''),
                'source' => $src,
                'recommended_action' => $action,
                'rationale' => Str::limit(trim((string) ($item['rationale'] ?? 'Target potensial sesuai profil bisnis')), 180, ''),
            ];
        }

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
