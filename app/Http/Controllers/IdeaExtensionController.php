<?php

namespace App\Http\Controllers;

use App\Models\DmExtensionToken;
use App\Models\Idea;
use App\Models\IdeaColumn;
use App\Models\MediaAsset;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class IdeaExtensionController extends Controller
{
    /**
     * Return user profile, accessible workspaces (each with its columns), and active Kanban columns
     * for external apps (e.g. Gemini Canvas) scoped strictly to the token's workspace access.
     */
    public function context(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request);
        if (! $auth instanceof DmExtensionToken) {
            return $auth;
        }

        /** @var User $user */
        $user = $auth->user;
        $requestedWs = trim((string) $request->query('workspace_id', ''));
        $activeWs = $this->resolveTargetWorkspaceId($user, $requestedWs);

        if ($activeWs === false) {
            return $this->jsonCors(['ok' => false, 'message' => 'Tidak memiliki akses ke workspace tersebut.'], 403);
        }

        $workspaces = collect($this->accessibleWorkspaces($user))->map(function (array $ws) use ($user) {
            $cols = IdeaColumn::ensureDefaults($user, $ws['id']);
            $ws['columns'] = $this->serializeColumns($cols);

            return $ws;
        })->values()->all();

        $activeWorkspaceObj = $activeWs !== null
            ? collect($workspaces)->firstWhere('id', $activeWs)
            : null;

        $activeColumns = is_array($activeWorkspaceObj['columns'] ?? null)
            ? $activeWorkspaceObj['columns']
            : $this->serializeColumns(IdeaColumn::ensureDefaults($user, $activeWs));

        return $this->jsonCors([
            'ok' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'token_name' => $auth->name,
            'workspaces' => $workspaces,
            'active_workspace_id' => $activeWs,
            'columns' => $activeColumns,
            'ideas_url' => route('ideas.index'),
        ]);
    }

    /**
     * Save content idea + optional generated images (multipart, base64 data URI, or URL) from Gemini Canvas.
     */
    public function store(Request $request): JsonResponse
    {
        $auth = $this->authenticate($request);
        if (! $auth instanceof DmExtensionToken) {
            return $auth;
        }

        /** @var User $user */
        $user = $auth->user;
        $workspaceId = $this->resolveTargetWorkspaceId($user, $request->input('workspace_id'));
        if ($workspaceId === false) {
            return $this->jsonCors(['ok' => false, 'message' => 'Anda tidak memiliki akses ke workspace tujuan.'], 403);
        }

        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:5000'],
            'caption' => ['nullable', 'string', 'max:5000'],
            'column_id' => ['nullable', 'integer', 'min:1'],
            'column_name' => ['nullable', 'string', 'max:100'],
            'image_base64' => ['nullable'],
            'images_base64' => ['nullable', 'array', 'max:10'],
            'image_url' => ['nullable', 'url', 'max:2000'],
            'image_urls' => ['nullable', 'array', 'max:10'],
            'image_urls.*' => ['nullable', 'url', 'max:2000'],
        ]);

        $content = trim((string) ($validated['content'] ?? $validated['caption'] ?? ''));

        $columns = IdeaColumn::ensureDefaults($user, $workspaceId);
        $col = null;
        if (! empty($validated['column_id'])) {
            $col = $columns->firstWhere('id', (int) $validated['column_id']);
            if (! $col) {
                return $this->jsonCors(['ok' => false, 'message' => 'Kolom ide tujuan tidak ditemukan pada workspace ini.'], 404);
            }
        } elseif (! empty($validated['column_name'])) {
            $needle = strtolower(trim((string) $validated['column_name']));
            $col = $columns->first(fn (IdeaColumn $c) => strtolower(trim((string) $c->name)) === $needle);
        }
        $col = $col ?: $columns->first();
        if (! $col) {
            return $this->jsonCors(['ok' => false, 'message' => 'Kolom ide tidak tersedia.'], 422);
        }

        $savedAssets = [];

        // 1. Multipart files: `images[]`, `files[]`, `image`, or `file`
        $uploadedFiles = $this->extractUploadedFiles($request);
        foreach ($uploadedFiles as $file) {
            $asset = $this->storeUploadedFileAsAsset($file);
            if ($asset) {
                $savedAssets[] = $asset;
            }
        }

        // 2. Base64 data URIs or raw base64 payloads (`images_base64[]` or `image_base64`)
        $base64Inputs = [];
        if ($request->filled('image_base64')) {
            $base64Inputs[] = $request->input('image_base64');
        }
        if (is_array($validated['images_base64'] ?? null)) {
            foreach ($validated['images_base64'] as $entry) {
                $base64Inputs[] = $entry;
            }
        }
        foreach ($base64Inputs as $idx => $entry) {
            $asset = $this->storeBase64AsAsset($entry, $idx + 1);
            if ($asset) {
                $savedAssets[] = $asset;
            }
        }

        // 3. Public image URLs (`image_url` or `image_urls[]`)
        $urls = [];
        if (! empty($validated['image_url'])) {
            $urls[] = (string) $validated['image_url'];
        }
        foreach ((array) ($validated['image_urls'] ?? []) as $u) {
            if (is_string($u) && trim($u) !== '') {
                $urls[] = trim($u);
            }
        }
        foreach (array_slice(array_unique($urls), 0, 10) as $idx => $imgUrl) {
            $asset = $this->downloadUrlAsAsset($imgUrl, $idx + 1);
            if ($asset) {
                $savedAssets[] = $asset;
            }
        }

        if ($content === '' && $savedAssets === []) {
            return $this->jsonCors([
                'ok' => false,
                'message' => 'Kirim minimal caption/content atau minimal 1 gambar untuk disimpan sebagai ide.',
            ], 422);
        }

        if ($content === '' && $savedAssets !== []) {
            $content = 'Ide visual dari Gemini Canvas';
        }

        $mediaAssetIds = collect($savedAssets)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $maxOrder = (int) Idea::query()->where('column_id', $col->id)->max('sort_order');

        $idea = Idea::query()->create([
            'workspace_id' => $col->workspace_id,
            'user_id' => $user->id,
            'column_id' => $col->id,
            'content' => $content,
            'media_asset_ids' => $mediaAssetIds !== [] ? $mediaAssetIds : null,
            'sort_order' => $maxOrder + 1,
        ]);

        return $this->jsonCors([
            'ok' => true,
            'idea' => [
                'id' => (int) $idea->id,
                'workspace_id' => $idea->workspace_id,
                'column_id' => (int) $col->id,
                'column_name' => (string) $col->name,
                'content' => (string) $idea->content,
                'media_asset_ids' => $mediaAssetIds,
                'media' => $this->serializeMedia($savedAssets),
                'ideas_url' => route('ideas.index'),
                'create_post_url' => route('posts.create', ['idea' => $idea->id]),
            ],
            'message' => "Ide tersimpan ke kolom \"{$col->name}\" (".count($mediaAssetIds).' media).',
        ], 201);
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function extractUploadedFiles(Request $request): array
    {
        $collected = [];
        foreach (['images', 'files', 'image', 'file'] as $key) {
            if (! $request->hasFile($key)) {
                continue;
            }
            $entry = $request->file($key);
            if ($entry instanceof UploadedFile) {
                $collected[] = $entry;
            } elseif (is_array($entry)) {
                foreach ($entry as $item) {
                    if ($item instanceof UploadedFile) {
                        $collected[] = $item;
                    }
                }
            }
        }

        return array_slice($collected, 0, 10);
    }

    private function storeUploadedFileAsAsset(UploadedFile $file): ?MediaAsset
    {
        if (! $file->isValid()) {
            return null;
        }
        $mime = trim((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        if ($mime !== '' && ! str_starts_with($mime, 'image/') && ! str_starts_with($mime, 'video/')) {
            return null;
        }

        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'png')));
        $storedName = 'canvas_'.Str::lower(Str::random(10)).'.'.$ext;
        $diskPath = Storage::disk('local')->putFileAs('gallery_uploads', $file, $storedName) ?: ('gallery_uploads/'.$storedName);
        $rawBytes = @file_get_contents($file->getRealPath() ?: $file->getPathname());
        $origName = $file->getClientOriginalName() ?: $storedName;

        return MediaAsset::recordAsset([
            'stored_file' => $storedName,
            'disk_path' => $diskPath,
            'original_name' => $origName,
            'renamed_name' => $origName,
            'mime_type' => $mime !== '' ? $mime : null,
            'file_size' => (int) ($file->getSize() ?: (is_string($rawBytes) ? strlen($rawBytes) : 0)),
            'source_type' => 'gemini_canvas',
        ], is_string($rawBytes) ? $rawBytes : null);
    }

    private function storeBase64AsAsset(mixed $entry, int $index): ?MediaAsset
    {
        $raw = '';
        $filename = '';
        if (is_array($entry)) {
            $raw = trim((string) ($entry['data'] ?? $entry['base64'] ?? ''));
            $filename = trim((string) ($entry['filename'] ?? $entry['name'] ?? ''));
        } elseif (is_string($entry)) {
            $raw = trim($entry);
        }

        if ($raw === '') {
            return null;
        }

        $mime = 'image/png';
        $ext = 'png';
        if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/s', $raw, $m)) {
            $mime = strtolower($m[1]);
            $raw = $m[2];
            $ext = match ($mime) {
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => 'png',
            };
        }

        $decoded = base64_decode(preg_replace('/\s+/', '', $raw) ?: '', true);
        if (! is_string($decoded) || $decoded === '' || strlen($decoded) > 25 * 1024 * 1024) {
            return null;
        }

        $storedName = 'canvas_'.Str::lower(Str::random(10)).'.'.$ext;
        $diskPath = 'gallery_uploads/'.$storedName;
        Storage::disk('local')->put($diskPath, $decoded);

        $displayName = $filename !== '' ? basename($filename) : "gemini-canvas-{$index}.{$ext}";

        return MediaAsset::recordAsset([
            'stored_file' => $storedName,
            'disk_path' => $diskPath,
            'original_name' => $displayName,
            'renamed_name' => $displayName,
            'mime_type' => $mime,
            'file_size' => strlen($decoded),
            'source_type' => 'gemini_canvas',
        ], $decoded);
    }

    private function downloadUrlAsAsset(string $url, int $index): ?MediaAsset
    {
        $parsed = parse_url($url);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return null;
        }

        $resolvedIp = @gethostbyname($host);
        if (is_string($resolvedIp) && filter_var($resolvedIp, FILTER_VALIDATE_IP) && ! filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        try {
            $res = Http::timeout(20)->get($url);
            if (! $res->successful()) {
                return null;
            }
            $bytes = $res->body();
            if ($bytes === '' || strlen($bytes) > 25 * 1024 * 1024) {
                return null;
            }
            $contentType = strtolower(trim(explode(';', (string) $res->header('Content-Type'))[0]));
            if ($contentType !== '' && ! str_starts_with($contentType, 'image/')) {
                return null;
            }
            $ext = match ($contentType) {
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => 'png',
            };
            $storedName = 'canvas_'.Str::lower(Str::random(10)).'.'.$ext;
            $diskPath = 'gallery_uploads/'.$storedName;
            Storage::disk('local')->put($diskPath, $bytes);

            $displayName = "gemini-canvas-url-{$index}.{$ext}";

            return MediaAsset::recordAsset([
                'stored_file' => $storedName,
                'disk_path' => $diskPath,
                'original_name' => $displayName,
                'renamed_name' => $displayName,
                'mime_type' => $contentType !== '' ? $contentType : 'image/png',
                'file_size' => strlen($bytes),
                'source_type' => 'gemini_canvas',
            ], $bytes);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  Collection<int, IdeaColumn>  $columns
     * @return array<int, array<string, mixed>>
     */
    private function serializeColumns(Collection $columns): array
    {
        return $columns->map(fn (IdeaColumn $c) => [
            'id' => (int) $c->id,
            'workspace_id' => $c->workspace_id !== null ? (string) $c->workspace_id : null,
            'name' => (string) $c->name,
            'sort_order' => (int) $c->sort_order,
            'is_ready_column' => (bool) $c->is_ready_column,
        ])->values()->all();
    }

    /**
     * @param  array<int, MediaAsset>  $assets
     * @return array<int, array<string, mixed>>
     */
    private function serializeMedia(array $assets): array
    {
        return array_map(fn (MediaAsset $asset) => [
            'media_asset_id' => (int) $asset->id,
            'name' => (string) ($asset->renamed_name ?: ($asset->original_name ?: $asset->stored_file)),
            'mime_type' => $asset->mime_type,
            'preview_url' => route('gallery.preview', $asset),
        ], $assets);
    }

    private function authenticate(Request $request): DmExtensionToken|JsonResponse
    {
        $plain = $request->bearerToken() ?: $request->header('X-Extension-Token') ?: $request->header('X-API-Key');
        $record = DmExtensionToken::authenticatePlainToken($plain);
        if (! $record) {
            return $this->jsonCors([
                'ok' => false,
                'message' => 'Token Integrasi tidak valid atau sudah dicabut. Buat token baru di halaman Ide atau Grup Target.',
            ], 401);
        }

        return $record;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function accessibleWorkspaces(User $user): array
    {
        if (! Schema::hasTable('workspaces')) {
            return [];
        }

        return $user->accessibleWorkspacesQuery()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['workspaces.id', 'workspaces.name', 'workspaces.is_default'])
            ->map(fn (Workspace $w) => [
                'id' => (string) $w->id,
                'name' => (string) $w->name,
                'is_default' => (bool) $w->is_default,
            ])
            ->values()
            ->all();
    }

    private function resolveTargetWorkspaceId(User $user, mixed $requested): string|null|false
    {
        $ws = trim((string) ($requested ?? ''));
        if ($ws !== '') {
            return $user->canAccessWorkspaceId($ws) ? $ws : false;
        }

        if (! Schema::hasTable('workspaces')) {
            return null;
        }

        $first = $user->accessibleWorkspacesQuery()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->value('workspaces.id');

        return $first ? (string) $first : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function jsonCors(array $payload, int $status = 200): JsonResponse
    {
        return response()
            ->json($payload, $status)
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Extension-Token, X-API-Key, Accept');
    }
}
