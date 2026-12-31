<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Services\BulkAiService;
use App\Services\RecurringPostService;
use App\Services\SpreadsheetReaderService;
use App\Services\TebarAccountService;
use App\Services\TebarPostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Throwable;
use ZipArchive;

class BulkPostController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
        private readonly TebarPostService $postService,
        private readonly SpreadsheetReaderService $spreadsheetReader,
        private readonly BulkAiService $bulkAiService,
        private readonly RecurringPostService $recurringPostService,
    ) {}

    /**
     * Render the dedicated Bulk Post AI Generator & Scheduler page (/posts/bulk).
     */
    public function index(Request $request): View
    {
        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);
        $accountsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, $request->boolean('refresh'));

        $sessionAi = (array) $request->session()->get('tebar_bulk_ai', []);
        $effectiveAi = $this->bulkAiService->resolveConfig($sessionAi);

        $bulkDraftsCount = LocalDraft::tableReady()
            ? LocalDraft::query()->where('kind', 'bulk')->forWorkspace((string) ($accountsPayload['profile_id'] ?? ''))->count()
            : 0;

        $initialDraft = null;
        $draftId = (int) $request->query('draft', 0);
        if ($draftId > 0 && LocalDraft::tableReady()) {
            $found = LocalDraft::query()->where('kind', 'bulk')->find($draftId);
            if ($found) {
                $found->reconcileDeletedGalleryMedia(null, true);
                $initialDraft = $found->toSummaryArray(true);
            }
        }

        return view('posts-bulk', [
            'payload' => $accountsPayload,
            'activeNav' => 'posts',
            'bulkDraftsCount' => $bulkDraftsCount,
            'initialDraft' => $initialDraft,
            'aiUiConfig' => [
                'provider' => $effectiveAi['provider'],
                'openai_base_url' => $effectiveAi['openai']['base_url'],
                'openai_text_model' => $effectiveAi['openai']['text_model'],
                'openai_image_model' => $effectiveAi['openai']['image_model'],
                'has_openai_key' => $effectiveAi['openai']['api_key'] !== '',
                'cloudflare_account_id' => $effectiveAi['cloudflare']['account_id'],
                'cloudflare_text_model' => $effectiveAi['cloudflare']['text_model'],
                'cloudflare_image_model' => $effectiveAi['cloudflare']['image_model'],
                'has_cloudflare_token' => $effectiveAi['cloudflare']['api_token'] !== '',
            ],
        ]);
    }

    /**
     * Save AI provider credentials & defaults (OpenAI-compatible & Cloudflare Workers AI) to `settings` table.
     */
    public function saveAiConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'in:openai,cloudflare'],
            'openai_base_url' => ['nullable', 'url', 'max:255'],
            'openai_api_key' => ['nullable', 'string', 'max:300'],
            'openai_text_model' => ['nullable', 'string', 'max:120'],
            'openai_image_model' => ['nullable', 'string', 'max:120'],
            'cloudflare_account_id' => ['nullable', 'string', 'max:120'],
            'cloudflare_api_token' => ['nullable', 'string', 'max:300'],
            'cloudflare_text_model' => ['nullable', 'string', 'max:150'],
            'cloudflare_image_model' => ['nullable', 'string', 'max:150'],
        ]);

        $pairs = [
            'ai.provider' => $validated['provider'],
        ];

        $optionalMap = [
            'openai_base_url' => ['key' => 'ai.openai.base_url', 'default' => 'https://api.openai.com/v1'],
            'openai_text_model' => ['key' => 'ai.openai.text_model', 'default' => 'gpt-4o-mini'],
            'openai_image_model' => ['key' => 'ai.openai.image_model', 'default' => 'gpt-image-1'],
            'cloudflare_account_id' => ['key' => 'ai.cloudflare.account_id', 'default' => ''],
            'cloudflare_text_model' => ['key' => 'ai.cloudflare.text_model', 'default' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast'],
            'cloudflare_image_model' => ['key' => 'ai.cloudflare.image_model', 'default' => '@cf/runwayml/stable-diffusion-v1-5-img2img'],
        ];

        foreach ($optionalMap as $input => $meta) {
            if ($request->exists($input)) {
                $pairs[$meta['key']] = $validated[$input] ?? $meta['default'];
            }
        }

        if (trim((string) ($validated['openai_api_key'] ?? '')) !== '') {
            $pairs['ai.openai.api_key'] = trim((string) $validated['openai_api_key']);
        }

        if (trim((string) ($validated['cloudflare_api_token'] ?? '')) !== '') {
            $pairs['ai.cloudflare.api_token'] = trim((string) $validated['cloudflare_api_token']);
        }

        Setting::setMany($pairs);
        $request->session()->forget('tebar_bulk_ai');
        Cache::flush();

        $resolved = $this->bulkAiService->resolveConfig();

        return response()->json([
            'ok' => true,
            'ai_config' => [
                'provider' => $resolved['provider'],
                'openai_base_url' => $resolved['openai']['base_url'],
                'openai_text_model' => $resolved['openai']['text_model'],
                'openai_image_model' => $resolved['openai']['image_model'],
                'has_openai_key' => $resolved['openai']['api_key'] !== '',
                'cloudflare_account_id' => $resolved['cloudflare']['account_id'],
                'cloudflare_text_model' => $resolved['cloudflare']['text_model'],
                'cloudflare_image_model' => $resolved['cloudflare']['image_model'],
                'has_cloudflare_token' => $resolved['cloudflare']['api_token'] !== '',
            ],
        ]);
    }

    /**
     * Parse an uploaded .xlsx or .csv file into rows for column mapping.
     */
    public function parseExcel(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension());

        try {
            $parsed = $this->spreadsheetReader->parseFile($this->resolveUploadedPath($file), $ext);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'file_name' => $file->getClientOriginalName(),
            'columns_count' => $parsed['columns_count'],
            'total_rows' => $parsed['total_rows'],
            'raw_rows' => array_slice($parsed['raw_rows'], 0, 500),
        ]);
    }

    /**
     * Store the 1 reference image and optional Option-B transparent overlay PNG for a bulk batch.
     */
    public function uploadAssets(Request $request): JsonResponse
    {
        $request->validate([
            'reference_image' => ['required', 'image', 'max:15360'],
            'overlay_image' => ['nullable', 'image', 'max:10240'],
        ]);

        $assetId = (string) Str::uuid();
        $baseDir = 'bulk_assets/'.$assetId;

        $ref = $request->file('reference_image');
        $refExt = strtolower((string) ($ref->getClientOriginalExtension() ?: 'png'));
        if (! in_array($refExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $refExt = 'png';
        }
        $refName = 'reference.'.$refExt;

        try {
            $refBytes = $this->readUploadedBytes($ref);
            Storage::disk('local')->put($baseDir.'/'.$refName, $refBytes);

            MediaAsset::recordAsset([
                'asset_id' => $assetId,
                'stored_file' => $refName,
                'disk_path' => $baseDir.'/'.$refName,
                'original_name' => $ref->getClientOriginalName(),
                'renamed_name' => $refName,
                'source_type' => 'reference',
            ], $refBytes);

            $overlayName = null;
            if ($request->hasFile('overlay_image')) {
                $ov = $request->file('overlay_image');
                $overlayName = 'overlay.png';
                $ovBytes = $this->readUploadedBytes($ov);
                Storage::disk('local')->put($baseDir.'/'.$overlayName, $ovBytes);
                MediaAsset::recordAsset([
                    'asset_id' => $assetId,
                    'stored_file' => $overlayName,
                    'disk_path' => $baseDir.'/'.$overlayName,
                    'original_name' => $ov->getClientOriginalName(),
                    'renamed_name' => $overlayName,
                    'source_type' => 'reference',
                ], $ovBytes);
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'asset_id' => $assetId,
            'reference_file' => $refName,
            'reference_ext' => $refExt,
            'reference_url' => route('api.bulk.preview', ['assetId' => $assetId, 'file' => $refName]),
            'overlay_file' => $overlayName,
            'overlay_url' => $overlayName ? route('api.bulk.preview', ['assetId' => $assetId, 'file' => $overlayName]) : null,
        ]);
    }

    /**
     * Upload 1 or multiple custom images (or .zip archive of images) manually in Step 5 (single-row or bulk spread).
     */
    public function uploadManualImages(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['nullable', 'uuid'],
            'source_type' => ['nullable', 'in:manual_single,manual_bulk'],
            'images' => ['required_without:zip_file', 'array', 'min:1', 'max:100'],
            'images.*' => ['required', 'file', 'max:102400'],
            'zip_file' => ['nullable', 'file', 'mimes:zip', 'max:102400'],
        ]);

        $assetId = ! empty($validated['asset_id']) ? (string) $validated['asset_id'] : (string) Str::uuid();
        $requestedSourceType = $validated['source_type'] ?? null;
        $uploaded = [];
        $hasZip = false;
        $maxImages = 500;
        $maxSingleImageBytes = 15 * 1024 * 1024;

        $inputFiles = [];
        foreach ($request->file('images', []) as $imgFile) {
            if ($imgFile instanceof UploadedFile) {
                $inputFiles[] = $imgFile;
            }
        }
        if ($request->file('zip_file') instanceof UploadedFile) {
            $inputFiles[] = $request->file('zip_file');
        }

        try {
            $seq = 0;
            foreach ($inputFiles as $file) {
                if ($this->isZipUpload($file)) {
                    $hasZip = true;
                    $extracted = $this->extractImagesFromZip($file, $maxImages - count($uploaded), $maxSingleImageBytes);
                    $effectiveType = $requestedSourceType ?: 'manual_bulk';
                    foreach ($extracted as $entry) {
                        $seq++;
                        $uploaded[] = $this->storeManualImageBytes(
                            $assetId,
                            $effectiveType,
                            $entry['name'],
                            $entry['ext'],
                            $entry['bytes'],
                            $seq
                        );
                    }
                    continue;
                }

                if (count($uploaded) >= $maxImages) {
                    break;
                }

                $ext = strtolower((string) ($file->getClientOriginalExtension() ?: 'png'));
                $mime = strtolower((string) ($file->getMimeType() ?: ''));
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && ! str_starts_with($mime, 'image/')) {
                    throw new RuntimeException('File "'.$file->getClientOriginalName().'" harus berupa gambar (JPG, PNG, WebP) atau arsip .ZIP.');
                }
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $ext = 'png';
                }

                $bytes = $this->readUploadedBytes($file);
                if (strlen($bytes) > $maxSingleImageBytes) {
                    throw new RuntimeException('Ukuran gambar "'.$file->getClientOriginalName().'" melebihi batas 15 MB.');
                }
                if (@getimagesizefromstring($bytes) === false) {
                    throw new RuntimeException('File "'.$file->getClientOriginalName().'" bukan gambar yang valid.');
                }

                $seq++;
                $effectiveType = $requestedSourceType ?: (count($inputFiles) > 1 ? 'manual_bulk' : 'manual_single');
                $uploaded[] = $this->storeManualImageBytes(
                    $assetId,
                    $effectiveType,
                    $file->getClientOriginalName(),
                    $ext,
                    $bytes,
                    $seq
                );
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        if ($uploaded === []) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'Tidak ada gambar valid yang berhasil diproses.'],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'asset_id' => $assetId,
            'from_zip' => $hasZip,
            'count' => count($uploaded),
            'items' => $uploaded,
        ]);
    }

    /**
     * Prepare 1 or multiple existing Gallery MediaAssets for use in Bulk Post rows (single or bulk spread).
     */
    public function useGalleryImages(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['nullable', 'uuid'],
            'media_asset_ids' => ['required', 'array', 'min:1', 'max:200'],
            'media_asset_ids.*' => ['required', 'integer', 'min:1'],
        ]);

        $fallbackAssetId = ! empty($validated['asset_id']) ? (string) $validated['asset_id'] : (string) Str::uuid();
        $ids = array_values(array_unique(array_map('intval', $validated['media_asset_ids'])));
        $assetsById = MediaAsset::query()->whereIn('id', $ids)->get()->keyBy('id');

        $prepared = [];
        foreach ($ids as $id) {
            /** @var MediaAsset|null $asset */
            $asset = $assetsById->get($id);
            if (! $asset || ! is_string($asset->disk_path) || $asset->disk_path === '' || ! Storage::disk('local')->exists($asset->disk_path)) {
                continue;
            }

            $assetUuid = (string) ($asset->asset_id ?? '');
            $storedFile = basename((string) $asset->stored_file);
            $expectedBulkPath = $assetUuid !== '' && $storedFile !== '' ? 'bulk_assets/'.$assetUuid.'/'.$storedFile : '';

            if (Str::isUuid($assetUuid) && $expectedBulkPath !== '' && Storage::disk('local')->exists($expectedBulkPath)) {
                $targetAssetId = $assetUuid;
                $targetFile = $storedFile;
            } else {
                $ext = strtolower(pathinfo($storedFile ?: $asset->disk_path, PATHINFO_EXTENSION) ?: 'png');
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $ext = 'png';
                }
                $targetAssetId = $fallbackAssetId;
                $targetFile = 'gal_'.$asset->id.'_'.Str::lower(Str::random(6)).'.'.$ext;
                Storage::disk('local')->put(
                    'bulk_assets/'.$targetAssetId.'/'.$targetFile,
                    (string) Storage::disk('local')->get($asset->disk_path)
                );
            }

            $prepared[] = [
                'media_asset_id' => $asset->id,
                'asset_id' => $targetAssetId,
                'stored_file' => $targetFile,
                'original_name' => $asset->renamed_name ?: ($asset->original_name ?: $targetFile),
                'preview_url' => route('api.bulk.preview', ['assetId' => $targetAssetId, 'file' => $targetFile]),
            ];
        }

        if ($prepared === []) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'Gambar yang dipilih dari galeri tidak ditemukan di penyimpanan lokal.'],
            ], 404);
        }

        return response()->json([
            'ok' => true,
            'asset_id' => $fallbackAssetId,
            'count' => count($prepared),
            'items' => $prepared,
        ]);
    }

    /**
     * Persist one manual/ZIP-extracted image into local bulk storage and record it in MediaAsset.
     *
     * @return array<string, mixed>
     */
    private function storeManualImageBytes(
        string $assetId,
        string $sourceType,
        string $originalName,
        string $ext,
        string $bytes,
        int $sequence
    ): array {
        $baseDir = 'bulk_assets/'.$assetId;
        $storedFile = 'manual_'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT).'_'.Str::lower(Str::random(6)).'.'.$ext;
        $diskPath = $baseDir.'/'.$storedFile;

        Storage::disk('local')->put($diskPath, $bytes);

        $assetRow = MediaAsset::recordAsset([
            'asset_id' => $assetId,
            'stored_file' => $storedFile,
            'disk_path' => $diskPath,
            'original_name' => $originalName,
            'renamed_name' => $originalName,
            'source_type' => $sourceType,
        ], $bytes);

        return [
            'media_asset_id' => $assetRow?->id,
            'stored_file' => $storedFile,
            'original_name' => $originalName,
            'ext' => $ext,
            'preview_url' => route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]),
        ];
    }

    /**
     * Determine whether an uploaded file is a ZIP archive.
     */
    private function isZipUpload(UploadedFile $file): bool
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === 'zip') {
            return true;
        }

        $mime = strtolower((string) ($file->getMimeType() ?: ''));

        return in_array($mime, ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'], true);
    }

    /**
     * Extract valid image files (JPG, PNG, WebP) from an uploaded ZIP archive in natural filename order.
     *
     * @return array<int, array{name: string, ext: string, bytes: string}>
     */
    private function extractImagesFromZip(UploadedFile $file, int $limit, int $maxSingleImageBytes): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia untuk mengekstrak file ZIP.');
        }

        $zipPath = $this->resolveUploadedPath($file);
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File ZIP tidak valid atau tidak bisa dibuka.');
        }

        $entries = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) $zip->getNameIndex($i);
                if ($entryName === '' || str_ends_with($entryName, '/')) {
                    continue;
                }
                if (str_starts_with($entryName, '__MACOSX/') || str_contains($entryName, '../')) {
                    continue;
                }

                $baseName = basename($entryName);
                if ($baseName === '' || str_starts_with($baseName, '.')) {
                    continue;
                }

                $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    continue;
                }

                $entries[] = ['index' => $i, 'name' => $baseName, 'ext' => $ext];
            }

            if ($entries === []) {
                throw new RuntimeException('Tidak ada file gambar (JPG, PNG, WebP) yang ditemukan di dalam file ZIP.');
            }

            usort($entries, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

            $results = [];
            foreach ($entries as $entry) {
                if (count($results) >= max(1, $limit)) {
                    break;
                }

                $bytes = $zip->getFromIndex($entry['index']);
                if (! is_string($bytes) || $bytes === '') {
                    continue;
                }
                if (strlen($bytes) > $maxSingleImageBytes) {
                    continue;
                }
                if (@getimagesizefromstring($bytes) === false) {
                    continue;
                }

                $results[] = [
                    'name' => $entry['name'],
                    'ext' => $entry['ext'],
                    'bytes' => $bytes,
                ];
            }
        } finally {
            $zip->close();
        }

        if ($results === []) {
            throw new RuntimeException('Semua file gambar di dalam ZIP rusak atau melebihi batas ukuran 15 MB.');
        }

        return $results;
    }

    /**
     * Generate 1 item's caption, open-prompt renamed filename, and image (Option A or Option B).
     */
    public function generateItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'uuid'],
            'media_asset_id' => ['nullable', 'integer', 'min:1'],
            'reference_file' => ['required_without:manual_file', 'nullable', 'string', 'max:80'],
            'manual_file' => ['nullable', 'string', 'max:80'],
            'overlay_file' => ['nullable', 'string', 'max:64'],
            'index' => ['required', 'integer', 'min:1'],
            'platform' => ['nullable', 'string', 'max:40'],
            'variables' => ['required', 'array'],
            'title_template' => ['nullable', 'string', 'max:1000'],
            'caption_prompt' => ['required', 'string', 'max:4000'],
            'hashtag_template' => ['nullable', 'string', 'max:1000'],
            'filename_prompt' => ['nullable', 'string', 'max:1500'],
            'image_mode' => ['required', 'in:option_a,option_b'],
            'use_ai_text' => ['boolean'],
            'use_ai_image' => ['boolean'],
            'image_prompt' => ['nullable', 'string', 'max:2000'],
            'fixed_rules' => ['nullable', 'string', 'max:1500'],
            'banner_text' => ['nullable', 'string', 'max:300'],
            'banner_position' => ['nullable', 'in:top,bottom'],
            'ai_override' => ['nullable', 'array'],
        ]);

        $assetId = $validated['asset_id'];
        $manualFile = ! empty($validated['manual_file']) ? basename((string) $validated['manual_file']) : null;
        $refFile = $manualFile ?: basename((string) $validated['reference_file']);
        $refPath = 'bulk_assets/'.$assetId.'/'.$refFile;
        if (! Storage::disk('local')->exists($refPath)) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $manualFile ? 'File gambar upload manual tidak ditemukan.' : 'Gambar acuan tidak ditemukan. Silakan upload ulang.'],
            ], 404);
        }

        $overlayBytes = null;
        if (! empty($validated['overlay_file'])) {
            $ovPath = 'bulk_assets/'.$assetId.'/'.basename((string) $validated['overlay_file']);
            if (Storage::disk('local')->exists($ovPath)) {
                $overlayBytes = Storage::disk('local')->get($ovPath);
            }
        }

        $sessionAi = (array) $request->session()->get('tebar_bulk_ai', []);
        $overrideAi = array_filter((array) ($validated['ai_override'] ?? []), fn ($v) => $v !== null && $v !== '');
        $aiConfig = $this->bulkAiService->resolveConfig(array_merge($sessionAi, $overrideAi));

        $variables = [];
        foreach ($validated['variables'] as $k => $v) {
            $variables[(string) $k] = is_array($v)
                ? trim(implode(' ', array_map(fn ($item) => is_scalar($item) ? (string) $item : '', $v)))
                : (is_scalar($v) ? (string) $v : '');
        }
        $variables['index'] = str_pad((string) $validated['index'], 2, '0', STR_PAD_LEFT);

        $useAiText = (bool) ($validated['use_ai_text'] ?? true);
        $useAiImage = $manualFile !== null ? false : (bool) ($validated['use_ai_image'] ?? true);
        $refBytes = (string) Storage::disk('local')->get($refPath);
        $outExt = ($manualFile === null && ($validated['image_mode'] === 'option_b' || $useAiImage))
            ? 'png'
            : (pathinfo($refFile, PATHINFO_EXTENSION) ?: 'png');

        try {
            $textAssets = $this->bulkAiService->generateTextAssets(
                $aiConfig,
                $validated['caption_prompt'],
                (string) ($validated['filename_prompt'] ?? ''),
                $variables,
                $useAiText,
                $outExt,
                (string) ($validated['platform'] ?? 'instagram'),
                (string) ($validated['title_template'] ?? ''),
                (string) ($validated['hashtag_template'] ?? '')
            );

            if ($manualFile !== null) {
                $generatedBytes = $refBytes;
                $storedFile = $manualFile;
            } else {
                $generatedBytes = $this->bulkAiService->generateImageAsset(
                    $aiConfig,
                    $refBytes,
                    $refFile,
                    [
                        'image_mode' => $validated['image_mode'],
                        'use_ai_image' => $useAiImage,
                        'image_prompt' => $validated['image_prompt'] ?? '',
                        'fixed_rules' => $validated['fixed_rules'] ?? '',
                        'banner_text' => $validated['banner_text'] ?? '',
                        'banner_position' => $validated['banner_position'] ?? 'bottom',
                        'overlay_bytes' => $overlayBytes,
                    ],
                    $variables
                );
                $storedFile = 'gen_'.str_pad((string) $validated['index'], 3, '0', STR_PAD_LEFT).'_'.Str::lower(Str::random(6)).'.'.$outExt;
                Storage::disk('local')->put('bulk_assets/'.$assetId.'/'.$storedFile, $generatedBytes);
            }
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => $e->getMessage()],
            ], 422);
        }

        $assetRecord = ! empty($validated['media_asset_id'])
            ? MediaAsset::query()->find((int) $validated['media_asset_id'])
            : null;
        if (! $assetRecord) {
            $assetRecord = MediaAsset::findByBulkFile($assetId, $storedFile);
        }
        if (! $assetRecord) {
            $assetRecord = MediaAsset::recordAsset([
                'asset_id' => $assetId,
                'stored_file' => $storedFile,
                'disk_path' => 'bulk_assets/'.$assetId.'/'.$storedFile,
                'original_name' => $storedFile,
                'renamed_name' => $textAssets['filename'],
                'source_type' => $manualFile !== null ? 'manual_single' : 'ai_generated',
            ], $generatedBytes);
        } elseif ($textAssets['filename'] !== '') {
            $assetRecord->update(['renamed_name' => $textAssets['filename']]);
        }

        return response()->json([
            'ok' => true,
            'media_asset_id' => $assetRecord?->id,
            'generated_file' => $storedFile,
            'preview_url' => route('api.bulk.preview', ['assetId' => $assetId, 'file' => $storedFile]),
            'filename' => $textAssets['filename'],
            'title' => $textAssets['title'],
            'hashtags' => $textAssets['hashtags'],
            'caption' => $textAssets['caption'],
        ]);
    }

    /**
     * Serve temporary generated or reference bulk image previews safely.
     */
    public function previewImage(string $assetId, string $file): HttpResponse
    {
        if (! Str::isUuid($assetId) || ! preg_match('/^[a-z0-9._-]+$/i', $file)) {
            abort(404);
        }

        $path = 'bulk_assets/'.$assetId.'/'.$file;
        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return response((string) Storage::disk('local')->get($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Dispatch/schedule a prepared bulk item across Tebar API, Aiograpi Instagram, and GOWA WhatsApp according to each account connection.
     */
    public function publishItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'uuid'],
            'media_asset_id' => ['nullable', 'integer', 'min:1'],
            'generated_file' => ['required', 'string', 'max:80'],
            'filename' => ['required', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:150'],
            'caption' => ['required', 'string', 'max:5000'],
            'account_id' => ['required_without:targets', 'nullable', 'string', 'max:120'],
            'platform' => ['required_without:targets', 'nullable', 'string', 'max:40'],
            'targets' => ['required_without:account_id', 'nullable', 'array', 'min:1'],
            'targets.*.account_id' => ['required', 'string', 'max:120'],
            'targets.*.platform' => ['required', 'string', 'max:40'],
            'targets.*.publish_via' => ['nullable', 'string', 'in:tebar,aiograpi,gowa'],
            'targets.*.platform_label' => ['nullable', 'string', 'max:60'],
            'targets.*.account_name' => ['nullable', 'string', 'max:120'],
            'targets.*.title' => ['nullable', 'string', 'max:150'],
            'targets.*.content' => ['nullable', 'string', 'max:5000'],
            'targets.*.options' => ['nullable', 'array'],
            'account_name' => ['nullable', 'string', 'max:120'],
            'keyword' => ['nullable', 'string', 'max:180'],
            'scheduled_at' => ['nullable', 'string', 'max:40'],
        ]);

        $assetId = $validated['asset_id'];
        $storedFile = basename($validated['generated_file']);
        $filePath = 'bulk_assets/'.$assetId.'/'.$storedFile;

        if (! Storage::disk('local')->exists($filePath)) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => 'File gambar hasil generate tidak ditemukan.'],
            ], 404);
        }

        $ext = pathinfo($storedFile, PATHINFO_EXTENSION) ?: 'png';
        $renamed = $this->bulkAiService->sanitizeFilename($validated['filename'], $ext);
        $bytes = (string) Storage::disk('local')->get($filePath);

        [$sessionKey, $sessionProfile] = $this->sessionCredentials($request);

        $assetRecord = ! empty($validated['media_asset_id'])
            ? MediaAsset::query()->find((int) $validated['media_asset_id'])
            : null;
        if (! $assetRecord) {
            $assetRecord = MediaAsset::findByBulkFile($assetId, $storedFile);
        }
        if (! $assetRecord) {
            $assetRecord = MediaAsset::recordAsset([
                'asset_id' => $assetId,
                'stored_file' => $storedFile,
                'disk_path' => $filePath,
                'original_name' => $storedFile,
                'renamed_name' => $renamed,
                'source_type' => str_starts_with($storedFile, 'manual_') ? 'manual_single' : 'ai_generated',
            ], $bytes);
        } elseif ($renamed !== '') {
            $assetRecord->update(['renamed_name' => $renamed]);
        }

        $rawTargets = ! empty($validated['targets'])
            ? $validated['targets']
            : [[
                'account_id' => (string) $validated['account_id'],
                'platform' => (string) $validated['platform'],
                'account_name' => $validated['account_name'] ?? null,
            ]];

        $accsPayload = $this->accountService->listAccounts($sessionKey, $sessionProfile, false);
        $accountMap = [];
        foreach ((array) ($accsPayload['accounts'] ?? []) as $acc) {
            $accountMap[(string) ($acc['id'] ?? '')] = $acc;
        }

        $hasMultiTargets = count($rawTargets) > 1;
        $tebarTargets = [];
        $tebarRawTargets = [];
        $directTargets = [];
        $directAiograpiTargets = [];
        $directRawTargets = [];

        foreach ($rawTargets as $rawTarget) {
            $aid = trim((string) ($rawTarget['account_id'] ?? ''));
            if ($aid === '') {
                continue;
            }
            $accInfo = $accountMap[$aid] ?? null;
            $provider = (string) ($accInfo['provider'] ?? '');
            $via = strtolower(trim((string) ($rawTarget['publish_via'] ?? '')));

            if ($via === '' && $provider === 'dual_instagram') {
                $tebarRawStatus = (string) ($accInfo['raw_status'] ?? 'active');
                $aiStatus = (string) ($accInfo['aiograpi_status'] ?? '');
                $via = ($tebarRawStatus !== 'active' && $aiStatus === 'active') ? 'aiograpi' : 'tebar';
            }

            $isGowa = str_starts_with($aid, 'wa:')
                || str_starts_with($aid, 'wa_nl:')
                || in_array($provider, ['gowa_whatsapp', 'gowa_whatsapp_newsletter'], true)
                || $via === 'gowa';

            $isAiograpi = ! $isGowa && (
                str_starts_with($aid, 'ig_priv:')
                || $provider === 'aiograpi_instagram'
                || $via === 'aiograpi'
            );

            $builtTarget = $this->buildPlatformTarget(
                $aid,
                (string) $rawTarget['platform'],
                $rawTarget['title'] ?? ($validated['title'] ?? null),
                $validated['caption'],
                $rawTarget['content'] ?? null,
                $hasMultiTargets
            );

            if (! empty($rawTarget['options']) && is_array($rawTarget['options'])) {
                $builtTarget['options'] = array_merge($builtTarget['options'] ?? [], $rawTarget['options']);
            }

            if ($isGowa || $isAiograpi) {
                if ($isAiograpi) {
                    $builtTarget['publish_via'] = 'aiograpi';
                    $directAiograpiTargets[] = $builtTarget;
                } else {
                    $builtTarget['publish_via'] = 'gowa';
                }
                $directTargets[] = $builtTarget;
                $directRawTargets[] = array_merge($rawTarget, ['_route' => $isAiograpi ? 'aiograpi' : 'gowa']);
            } else {
                $tebarTargets[] = $builtTarget;
                $tebarRawTargets[] = $rawTarget;
            }
        }

        $mediaAssetIds = $assetRecord ? [$assetRecord->id] : [];
        if ($directAiograpiTargets !== []) {
            if ($aiErr = $this->recurringPostService->validateAiograpiTargets([
                'media_asset_ids' => $mediaAssetIds,
                'media_ids' => [],
            ], $directAiograpiTargets)) {
                return response()->json([
                    'ok' => false,
                    'error' => ['message' => $aiErr],
                ], 422);
            }
        }

        $scheduledAt = trim((string) ($validated['scheduled_at'] ?? ''));
        $tebarOk = false;
        $directOk = false;
        $mediaId = '';
        $postId = '';
        $postData = null;
        $scheduleData = null;
        $aiograpiResults = [];
        $gowaResults = [];
        $succeededAccountIds = [];
        $allTargetIds = array_values(array_unique(array_filter(array_map(
            fn ($t) => trim((string) ($t['account_id'] ?? '')),
            $rawTargets
        ))));
        $messages = [];
        $partialErrors = [];
        $primaryErrorStatus = 422;

        // 1. Dispatch Tebar REST API targets (only upload media to Tebar if Tebar targets exist)
        if ($tebarTargets !== []) {
            $upload = $this->postService->uploadMedia($renamed, $bytes, $sessionKey, $sessionProfile);
            if (! $upload['ok']) {
                $errMsg = (string) ($upload['error']['message'] ?? 'Gagal upload media ke Tebar.');
                $partialErrors[] = 'Tebar API: '.$errMsg;
                $primaryErrorStatus = $upload['status'] >= 400 ? (int) $upload['status'] : 422;
            } else {
                $mediaId = (string) ($upload['body']['data']['id'] ?? $upload['body']['id'] ?? '');
                if ($mediaId === '') {
                    $partialErrors[] = 'Tebar API: ID media tidak dikembalikan oleh API Tebar.';
                } else {
                    $postRes = $this->postService->createPost([
                        'content' => $validated['caption'],
                        'media_ids' => [$mediaId],
                        'targets' => $tebarTargets,
                        'scheduled_at' => $scheduledAt !== '' ? $scheduledAt : null,
                    ], $sessionKey, $sessionProfile);

                    if (! $postRes['ok']) {
                        $errMsg = (string) ($postRes['error']['message'] ?? 'Gagal membuat jadwal post di Tebar.');
                        $partialErrors[] = 'Tebar API: '.$errMsg;
                        $primaryErrorStatus = $postRes['status'] >= 400 ? (int) $postRes['status'] : 422;
                    } else {
                        $tebarOk = true;
                        $postData = $postRes['body']['data'] ?? $postRes['body'];
                        $postId = is_array($postData) ? (string) ($postData['id'] ?? '') : '';
                        foreach ($tebarTargets as $tt) {
                            $succeededAccountIds[] = (string) ($tt['account_id'] ?? '');
                        }
                        $messages[] = 'Tebar API berhasil dijadwalkan.';

                        if ($assetRecord) {
                            $usageEntries = [];
                            foreach ($tebarRawTargets as $rawT) {
                                $usageEntries[] = [
                                    'context' => 'bulk_scheduled',
                                    'platform' => strtolower((string) $rawT['platform']),
                                    'platform_label' => (string) ($rawT['platform_label'] ?? ucfirst((string) $rawT['platform'])),
                                    'account_id' => (string) $rawT['account_id'],
                                    'account_name' => (string) ($rawT['account_name'] ?? $rawT['account_id']),
                                    'keyword' => (string) ($validated['keyword'] ?? ''),
                                    'scheduled_at' => $scheduledAt !== '' ? $scheduledAt : null,
                                    'tebar_post_id' => $postId !== '' ? $postId : null,
                                    'renamed_name' => $renamed,
                                    'caption_excerpt' => Str::limit($validated['caption'], 90),
                                ];
                            }
                            $assetRecord->appendUsages($usageEntries, $renamed, $mediaId);
                        }
                    }
                }
            }
        }

        // 2. Dispatch or schedule direct targets (Aiograpi Instagram & GOWA WhatsApp Status/Newsletter)
        if ($directTargets !== []) {
            $directPayload = [
                'content' => $validated['caption'],
                'targets' => $directTargets,
                'media_ids' => [],
                'media_asset_ids' => $mediaAssetIds,
                'media_urls' => [],
            ];

            if ($scheduledAt !== '') {
                $schedRes = $this->recurringPostService->createOneTimeSchedule(
                    $directPayload,
                    $scheduledAt,
                    $request->user(),
                    $sessionKey,
                    (string) ($sessionProfile ?? '')
                );

                if (! $schedRes['ok']) {
                    $partialErrors[] = (string) ($schedRes['error'] ?? 'Gagal menjadwalkan target langsung (Aiograpi/GOWA).');
                } else {
                    $schedule = $schedRes['schedule'];
                    $scheduleData = $this->recurringPostService->serializeSchedule($schedule);
                    $runRes = $schedRes['run_result'] ?? null;

                    if (is_array($runRes)) {
                        $aiograpiResults = is_array($runRes['aiograpi_results'] ?? null) ? $runRes['aiograpi_results'] : [];
                        $gowaResults = is_array($runRes['gowa_results'] ?? null) ? $runRes['gowa_results'] : [];
                        if (is_array($runRes['partial_errors'] ?? null)) {
                            $partialErrors = array_merge($partialErrors, $runRes['partial_errors']);
                        }
                        if (! empty($runRes['ok'])) {
                            $directOk = true;
                            $messages = array_merge($messages, is_array($runRes['messages'] ?? null) ? $runRes['messages'] : []);
                        } else {
                            $partialErrors[] = (string) ($runRes['error_message'] ?? 'Eksekusi langsung ke Aiograpi/GOWA gagal.');
                        }
                        foreach (array_merge($aiograpiResults, $gowaResults) as $dr) {
                            if (is_array($dr) && ! empty($dr['ok']) && ! empty($dr['account_id'])) {
                                $succeededAccountIds[] = (string) $dr['account_id'];
                            }
                        }
                    } else {
                        $directOk = true;
                        foreach ($directTargets as $dt) {
                            $succeededAccountIds[] = (string) ($dt['account_id'] ?? '');
                        }
                        $messages[] = 'Target Aiograpi/WhatsApp dijadwalkan untuk '.($schedule->start_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB');

                        if ($assetRecord) {
                            $directUsages = [];
                            foreach ($directRawTargets as $rawD) {
                                $routeTag = $rawD['_route'] === 'aiograpi' ? 'Instagram (Aiograpi)' : ((string) ($rawD['platform_label'] ?? 'WhatsApp (GOWA)'));
                                $directUsages[] = [
                                    'context' => 'bulk_scheduled',
                                    'platform' => strtolower((string) $rawD['platform']),
                                    'platform_label' => $routeTag,
                                    'account_id' => (string) $rawD['account_id'],
                                    'account_name' => (string) ($rawD['account_name'] ?? $rawD['account_id']),
                                    'keyword' => (string) ($validated['keyword'] ?? ''),
                                    'scheduled_at' => $scheduledAt,
                                    'tebar_post_id' => 'sched:'.$schedule->id,
                                    'renamed_name' => $renamed,
                                    'caption_excerpt' => Str::limit($validated['caption'], 90),
                                ];
                            }
                            $assetRecord->appendUsages($directUsages, $renamed);
                        }
                    }
                }
            } else {
                $dispatchRes = $this->recurringPostService->dispatchPayload(
                    $directPayload,
                    $accountMap,
                    $sessionKey,
                    $sessionProfile,
                    $request->user()
                );

                $aiograpiResults = $dispatchRes['aiograpi_results'];
                $gowaResults = $dispatchRes['gowa_results'];
                if ($dispatchRes['partial_errors'] !== []) {
                    $partialErrors = array_merge($partialErrors, $dispatchRes['partial_errors']);
                }
                if ($dispatchRes['ok']) {
                    $directOk = true;
                    $messages = array_merge($messages, $dispatchRes['messages']);
                } else {
                    $partialErrors[] = $dispatchRes['error_message'];
                }
                foreach (array_merge($aiograpiResults, $gowaResults) as $dr) {
                    if (is_array($dr) && ! empty($dr['ok']) && ! empty($dr['account_id'])) {
                        $succeededAccountIds[] = (string) $dr['account_id'];
                    }
                }
            }
        }

        $succeededAccountIds = array_values(array_unique(array_filter($succeededAccountIds)));
        $failedAccountIds = array_values(array_diff($allTargetIds, $succeededAccountIds));

        if (! $tebarOk && ! $directOk) {
            return response()->json([
                'ok' => false,
                'error' => ['message' => implode(' | ', array_unique($partialErrors)) ?: 'Gagal menjadwalkan konten.'],
                'partial_errors' => array_values(array_unique($partialErrors)),
                'succeeded_account_ids' => $succeededAccountIds,
                'failed_account_ids' => $failedAccountIds,
                'aiograpi_results' => $aiograpiResults,
                'gowa_results' => $gowaResults,
            ], $primaryErrorStatus);
        }

        return response()->json([
            'ok' => true,
            'media_id' => $mediaId !== '' ? $mediaId : null,
            'media_asset_id' => $assetRecord?->id,
            'uploaded_name' => $renamed,
            'targets_count' => count($tebarTargets) + count($directTargets),
            'tebar_dispatched' => $tebarOk,
            'direct_dispatched' => $directOk,
            'tebar_post_id' => $postId !== '' ? $postId : null,
            'schedule_id' => is_array($scheduleData) ? ($scheduleData['id'] ?? null) : null,
            'succeeded_account_ids' => $succeededAccountIds,
            'failed_account_ids' => $failedAccountIds,
            'post' => $postData,
            'schedule' => $scheduleData,
            'aiograpi_results' => $aiograpiResults,
            'gowa_results' => $gowaResults,
            'partial_errors' => array_values(array_unique($partialErrors)),
            'message' => implode(' ', array_unique($messages)),
        ], 201);
    }

    /**
     * Build one Tebar target payload with platform options and optional stricter length cap.
     *
     * @return array<string, mixed>
     */
    private function buildPlatformTarget(
        string $accountId,
        string $platform,
        ?string $title,
        string $masterCaption,
        ?string $overrideContent = null,
        bool $capStrictLength = false
    ): array {
        $platKey = strtolower(trim($platform));
        $target = ['account_id' => $accountId];
        $opts = [];

        if ($platKey === 'instagram') {
            $opts['format'] = 'feed';
        } elseif ($platKey === 'tiktok') {
            $opts['post_mode'] = 'direct';
            $opts['privacy_level'] = 'PUBLIC_TO_EVERYONE';
            $opts['allow_comment'] = true;
        } elseif ($platKey === 'threads') {
            $opts['reply_control'] = 'everyone';
        } elseif ($platKey === 'linkedin' || $platKey === 'linkedin_page') {
            $opts['visibility'] = 'PUBLIC';
        } elseif ($platKey === 'youtube') {
            $opts['title'] = trim((string) ($title ?? '')) ?: Str::limit($masterCaption, 95, '');
            $opts['privacy'] = 'public';
            $opts['made_for_kids'] = false;
        } elseif ($platKey === 'pinterest' && trim((string) ($title ?? '')) !== '') {
            $opts['title'] = Str::limit(trim((string) $title), 100, '');
        }

        if ($opts !== []) {
            $target['options'] = $opts;
        }

        if ($overrideContent !== null && trim($overrideContent) !== '') {
            $target['content'] = trim($overrideContent);
        } elseif ($capStrictLength) {
            $maxLen = match ($platKey) {
                'x' => 280,
                'threads' => 500,
                'pinterest' => 800,
                'telegram' => 1024,
                default => null,
            };
            if ($maxLen !== null && mb_strlen($masterCaption) > $maxLen) {
                $target['content'] = rtrim(mb_substr($masterCaption, 0, $maxLen - 1)).'…';
            }
        }

        return $target;
    }

    /**
     * Resolve an uploaded file's readable path cleanly even when PHP realpath() returns false on Windows temp dirs.
     */
    private function resolveUploadedPath(UploadedFile $file): string
    {
        if (! $file->isValid()) {
            throw new RuntimeException($file->getErrorMessage() ?: 'Upload file gagal diproses oleh PHP.');
        }

        $real = $file->getRealPath();
        if (is_string($real) && $real !== '' && is_file($real)) {
            return $real;
        }

        $pathname = $file->getPathname();
        if (is_string($pathname) && $pathname !== '' && is_file($pathname)) {
            return $pathname;
        }

        throw new RuntimeException('Path file upload sementara kosong/tidak ditemukan.');
    }

    /**
     * Read bytes from an uploaded file without failing when getRealPath() returns false.
     */
    private function readUploadedBytes(UploadedFile $file): string
    {
        $path = $this->resolveUploadedPath($file);
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Gagal membaca file upload dari penyimpanan sementara.');
        }

        return $bytes;
    }

    /**
     * Verify whether assigned Gallery media / local bulk files still exist (detects images deleted from Galeri).
     */
    public function verifyMedia(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'draft_id' => ['nullable', 'integer', 'exists:local_drafts,id'],
            'items' => ['nullable', 'array', 'max:1000'],
            'items.*.uid' => ['required', 'string', 'max:100'],
            'items.*.media_asset_id' => ['nullable', 'integer', 'min:1'],
            'items.*.asset_id' => ['nullable', 'string', 'max:100'],
            'items.*.file' => ['nullable', 'string', 'max:120'],
        ]);

        if (! empty($validated['draft_id']) && LocalDraft::tableReady()) {
            $draft = LocalDraft::query()->where('kind', 'bulk')->find((int) $validated['draft_id']);
            if ($draft) {
                $draft->reconcileDeletedGalleryMedia(null, true);
            }
        }

        $items = (array) ($validated['items'] ?? []);
        $mediaIds = [];
        foreach ($items as $it) {
            $mid = (int) ($it['media_asset_id'] ?? 0);
            if ($mid > 0) {
                $mediaIds[] = $mid;
            }
        }
        $mediaIds = array_values(array_unique($mediaIds));

        $canCheckTable = \Illuminate\Support\Facades\Schema::hasTable('media_assets');
        $existingAssets = ($canCheckTable && $mediaIds !== [])
            ? MediaAsset::query()->whereIn('id', $mediaIds)->get(['id', 'disk_path'])->keyBy('id')->all()
            : [];
        $disk = Storage::disk('local');

        $missingUids = [];
        foreach ($items as $it) {
            $uid = trim((string) ($it['uid'] ?? ''));
            if ($uid === '') {
                continue;
            }
            $mid = (int) ($it['media_asset_id'] ?? 0);
            $aUuid = trim((string) ($it['asset_id'] ?? ''));
            $file = basename(trim((string) ($it['file'] ?? '')));

            $isMissing = false;
            if ($mid > 0 && $canCheckTable) {
                /** @var MediaAsset|null $row */
                $row = $existingAssets[$mid] ?? null;
                if (! $row || (is_string($row->disk_path) && $row->disk_path !== '' && ! $disk->exists($row->disk_path))) {
                    $isMissing = true;
                }
            }
            if (! $isMissing && $aUuid !== '' && Str::isUuid($aUuid) && $file !== '') {
                if (! $disk->exists('bulk_assets/'.$aUuid.'/'.$file)) {
                    $isMissing = true;
                }
            }

            if ($isMissing) {
                $missingUids[] = $uid;
            }
        }

        return response()->json([
            'ok' => true,
            'missing_uids' => array_values(array_unique($missingUids)),
            'missing_count' => count($missingUids),
        ]);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function sessionCredentials(Request $request): array
    {
        $key = $request->session()->get('tebar_api_key');
        $profile = $request->session()->get('tebar_profile_id');

        return [
            is_string($key) && $key !== '' ? $key : null,
            is_string($profile) && $profile !== '' ? $profile : null,
        ];
    }
}
