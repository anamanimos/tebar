<?php

namespace App\Http\Controllers;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TebarAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly TebarAccountService $accountService,
    ) {}

    public function index(Request $request): View
    {
        $sessionKey = $request->session()->get('tebar_api_key');
        $sessionProfile = $request->session()->get('tebar_profile_id');
        $payload = $this->accountService->listAccounts(
            is_string($sessionKey) && $sessionKey !== '' ? $sessionKey : null,
            is_string($sessionProfile) && $sessionProfile !== '' ? $sessionProfile : null,
            false
        );

        $users = User::query()
            ->withCount(['ownedWorkspaces', 'memberWorkspaces'])
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'is_active' => (bool) $u->is_active,
                'owned_workspaces_count' => (int) $u->owned_workspaces_count,
                'member_workspaces_count' => (int) $u->member_workspaces_count,
                'created_at_formatted' => $u->created_at?->timezone('Asia/Jakarta')->format('d M Y') ?? '-',
            ])
            ->values()
            ->all();

        $ssoCfg = SsoController::resolveConfig();

        return view('users', [
            'payload' => $payload,
            'activeNav' => 'admin.users',
            'usersList' => $users,
            'erpConfig' => [
                'url' => $ssoCfg['url'],
                'host' => parse_url($ssoCfg['url'], PHP_URL_HOST) ?: 'app.damaijaya.my.id',
                'has_api_key' => $ssoCfg['api_key'] !== '',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_USER])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $user = User::query()->create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'is_active' => $request->boolean('is_active', true),
            'email_verified_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'message' => "User \"{$user->name}\" berhasil ditambahkan.",
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => (bool) $user->is_active,
            ],
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_USER])],
            'password' => ['nullable', 'string', 'min:6'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $acting = $request->user();
        $nextActive = $request->boolean('is_active', true);

        if ($acting && (int) $acting->id === (int) $user->id) {
            if (! $nextActive) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
                ], 422);
            }
            if ($validated['role'] !== User::ROLE_ADMIN) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Anda tidak dapat menurunkan role Admin Anda sendiri.',
                ], 422);
            }
        }

        $updates = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'role' => $validated['role'],
            'is_active' => $nextActive,
        ];

        if (! empty($validated['password'])) {
            $updates['password'] = Hash::make($validated['password']);
        }

        $user->update($updates);

        return response()->json([
            'ok' => true,
            'message' => "Data user \"{$user->name}\" diperbarui.",
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $acting = $request->user();
        if ($acting && (int) $acting->id === (int) $user->id) {
            return response()->json([
                'ok' => false,
                'message' => 'Anda tidak dapat menghapus akun yang sedang login.',
            ], 422);
        }

        $name = $user->name;
        $user->delete();

        return response()->json([
            'ok' => true,
            'message' => "User \"{$name}\" berhasil dihapus.",
        ]);
    }

    /**
     * Merge source user into target user atomically: transfers workspaces, memberships, media, drafts, settings & SSO link.
     */
    public function merge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_user_id' => ['required', 'integer', 'exists:users,id'],
            'target_user_id' => ['required', 'integer', 'exists:users,id', 'different:source_user_id'],
        ]);

        $acting = $request->user();
        $sourceId = (int) $validated['source_user_id'];
        $targetId = (int) $validated['target_user_id'];

        if ($acting && (int) $acting->id === $sourceId) {
            return response()->json([
                'ok' => false,
                'message' => 'Anda tidak dapat menggabungkan (menghapus) akun Anda sendiri sebagai Sumber. Pilih akun lain sebagai Sumber.',
            ], 422);
        }

        $source = User::query()->findOrFail($sourceId);
        $target = User::query()->findOrFail($targetId);

        $summary = DB::transaction(function () use ($source, $target): array {
            $movedOwned = 0;
            $movedMemberships = 0;
            $movedSettings = 0;
            $movedMedia = 0;
            $movedDrafts = 0;

            if (Schema::hasTable('workspaces') && Schema::hasColumn('workspaces', 'owner_id')) {
                $movedOwned = Workspace::query()
                    ->where('owner_id', $source->id)
                    ->update(['owner_id' => $target->id]);
            }

            if (Schema::hasTable('workspace_user')) {
                $ownedByTargetIds = Workspace::query()->where('owner_id', $target->id)->pluck('id')->all();
                $sourceMemberships = DB::table('workspace_user')->where('user_id', $source->id)->get();

                foreach ($sourceMemberships as $pivot) {
                    $alreadyTargetMember = DB::table('workspace_user')
                        ->where('workspace_id', $pivot->workspace_id)
                        ->where('user_id', $target->id)
                        ->exists();

                    if ($alreadyTargetMember || in_array($pivot->workspace_id, $ownedByTargetIds, true)) {
                        DB::table('workspace_user')->where('id', $pivot->id)->delete();
                    } else {
                        DB::table('workspace_user')
                            ->where('id', $pivot->id)
                            ->update(['user_id' => $target->id]);
                        $movedMemberships++;
                    }
                }

                if ($ownedByTargetIds !== []) {
                    DB::table('workspace_user')
                        ->whereIn('workspace_id', $ownedByTargetIds)
                        ->where('user_id', $target->id)
                        ->delete();
                }

                if (Schema::hasColumn('workspace_user', 'added_by')) {
                    DB::table('workspace_user')
                        ->where('added_by', $source->id)
                        ->update(['added_by' => $target->id]);
                }
            }

            if (Schema::hasTable('media_assets') && Schema::hasColumn('media_assets', 'user_id')) {
                $movedMedia = MediaAsset::query()
                    ->where('user_id', $source->id)
                    ->update(['user_id' => $target->id]);
            }

            if (Schema::hasTable('local_drafts') && Schema::hasColumn('local_drafts', 'user_id')) {
                $movedDrafts = LocalDraft::query()
                    ->where('user_id', $source->id)
                    ->update(['user_id' => $target->id]);
            }

            if (Schema::hasTable('settings') && Schema::hasColumn('settings', 'user_id')) {
                $sourceSettings = Setting::query()->where('user_id', $source->id)->get();
                foreach ($sourceSettings as $srcRow) {
                    $tgtRow = Setting::query()
                        ->where('user_id', $target->id)
                        ->where('key', $srcRow->key)
                        ->first();

                    if ($srcRow->key === 'ai.custom_providers' && $tgtRow) {
                        $srcList = json_decode((string) $srcRow->value, true);
                        $tgtList = json_decode((string) $tgtRow->value, true);
                        if (is_array($srcList) && $srcList !== []) {
                            $mergedMap = [];
                            foreach (is_array($tgtList) ? $tgtList : [] as $item) {
                                if (is_array($item) && ! empty($item['id'])) {
                                    $mergedMap[$item['id']] = $item;
                                }
                            }
                            foreach ($srcList as $item) {
                                if (is_array($item) && ! empty($item['id']) && ! isset($mergedMap[$item['id']])) {
                                    $mergedMap[$item['id']] = $item;
                                }
                            }
                            $tgtRow->update(['value' => (string) json_encode(array_values($mergedMap), JSON_UNESCAPED_UNICODE)]);
                            $movedSettings++;
                        }
                        $srcRow->delete();
                        continue;
                    }

                    if (! $tgtRow) {
                        $srcRow->update(['user_id' => $target->id]);
                        $movedSettings++;
                    } elseif (trim((string) $tgtRow->value) === '' && trim((string) $srcRow->value) !== '') {
                        $tgtRow->update(['value' => $srcRow->value]);
                        $srcRow->delete();
                        $movedSettings++;
                    } else {
                        $srcRow->delete();
                    }
                }
            }

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $source->id)->delete();
            }

            $capturedSsoProvider = $source->sso_provider;
            $capturedSsoId = $source->sso_id;
            $capturedVerifiedAt = $source->email_verified_at;
            $sourceName = $source->name;

            $source->delete();

            $targetUpdates = [];
            if (empty($target->sso_id) && ! empty($capturedSsoId)) {
                $targetUpdates['sso_provider'] = $capturedSsoProvider ?: 'damaijaya';
                $targetUpdates['sso_id'] = $capturedSsoId;
            }
            if ($target->email_verified_at === null && $capturedVerifiedAt !== null) {
                $targetUpdates['email_verified_at'] = $capturedVerifiedAt;
            }
            if ($targetUpdates !== []) {
                $target->update($targetUpdates);
            }

            return [
                'source_name' => $sourceName,
                'target_name' => $target->name,
                'moved_owned_workspaces' => $movedOwned,
                'moved_memberships' => $movedMemberships,
                'moved_media' => $movedMedia,
                'moved_drafts' => $movedDrafts,
                'moved_settings' => $movedSettings,
            ];
        });

        Cache::flush();

        $detailParts = [];
        if ($summary['moved_owned_workspaces'] > 0) {
            $detailParts[] = "{$summary['moved_owned_workspaces']} workspace pemilik";
        }
        if ($summary['moved_memberships'] > 0) {
            $detailParts[] = "{$summary['moved_memberships']} keanggotaan karyawan";
        }
        if ($summary['moved_media'] > 0) {
            $detailParts[] = "{$summary['moved_media']} media galeri";
        }
        if ($summary['moved_drafts'] > 0) {
            $detailParts[] = "{$summary['moved_drafts']} draft bulk";
        }
        if ($summary['moved_settings'] > 0) {
            $detailParts[] = "{$summary['moved_settings']} pengaturan";
        }
        $detailText = $detailParts !== [] ? ' (Dipindahkan: '.implode(', ', $detailParts).').' : '.';

        return response()->json([
            'ok' => true,
            'message' => "Akun \"{$summary['source_name']}\" berhasil di-merge ke \"{$summary['target_name']}\"{$detailText}",
            'summary' => $summary,
        ]);
    }

    /**
     * Fetch active users list from app.damaijaya.my.id (/api/v1/users) using X-API-Key.
     */
    public function fetchErpUsers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'erp_api_key' => ['nullable', 'string', 'max:255'],
            'save_api_key' => ['nullable', 'boolean'],
        ]);

        $cfg = SsoController::resolveConfig();
        $typedKey = trim((string) ($validated['erp_api_key'] ?? ''));
        $apiKey = $typedKey !== '' ? $typedKey : $cfg['api_key'];

        if ($apiKey === '') {
            return response()->json([
                'ok' => false,
                'needs_api_key' => true,
                'message' => 'API Key ERP (app.damaijaya.my.id) belum dikonfigurasi. Masukkan API Key dari menu API Management app.damaijaya.my.id.',
            ], 422);
        }

        if ($typedKey !== '' && $request->boolean('save_api_key', true)) {
            Setting::setMany(['sso.api_key' => $typedKey], 0);
            Cache::flush();
        }

        $search = trim((string) ($validated['search'] ?? ''));
        $page = (int) ($validated['page'] ?? 1);

        try {
            $query = [
                'page' => $page,
                'per_page' => 50,
                'status' => 1,
            ];
            if ($search !== '') {
                $query['search'] = $search;
            }

            $response = Http::timeout(15)
                ->acceptJson()
                ->withHeaders(['X-API-Key' => $apiKey])
                ->get($cfg['url'].'/api/v1/users', $query);

            if (! $response->successful()) {
                $err = (string) ($response->json('message') ?: "HTTP {$response->status()}");

                return response()->json([
                    'ok' => false,
                    'needs_api_key' => $response->status() === 401,
                    'message' => "Gagal mengambil data user dari {$cfg['url']}: {$err}",
                ], $response->status() === 401 ? 422 : 502);
            }

            $rows = $response->json('data');
            if (! is_array($rows)) {
                $rows = [];
            }

            $existingByEmail = User::query()
                ->get(['id', 'email', 'sso_id', 'role'])
                ->keyBy(fn (User $u) => strtolower(trim((string) $u->email)));
            $existingBySso = User::query()
                ->where('sso_provider', 'damaijaya')
                ->whereNotNull('sso_id')
                ->get(['id', 'sso_id'])
                ->keyBy(fn (User $u) => (string) $u->sso_id);

            $mapped = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                $name = trim((string) ($row['name'] ?? ''));
                if ($email === '' || $name === '') {
                    continue;
                }
                $erpId = isset($row['id']) ? (string) $row['id'] : '';
                $roleId = (int) ($row['role_id'] ?? 0);
                $roleName = trim((string) ($row['role_name'] ?? ''));
                $roleLower = strtolower($roleName);
                $suggestedRole = (in_array($roleId, [1, 2], true) || str_contains($roleLower, 'admin') || str_contains($roleLower, 'owner'))
                    ? User::ROLE_ADMIN
                    : User::ROLE_USER;

                $existing = ($erpId !== '' ? $existingBySso->get($erpId) : null) ?? $existingByEmail->get($email);

                $mapped[] = [
                    'erp_id' => $erpId,
                    'name' => $name,
                    'email' => $email,
                    'role_id' => $roleId,
                    'role_name' => $roleName !== '' ? $roleName : 'User ERP',
                    'suggested_role' => $suggestedRole,
                    'already_exists' => $existing !== null,
                    'existing_user_id' => $existing?->id,
                ];
            }

            return response()->json([
                'ok' => true,
                'users' => $mapped,
                'pagination' => $response->json('pagination') ?? ['total' => count($mapped), 'current_page' => $page],
                'has_saved_key' => true,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => "Koneksi ke {$cfg['url']} gagal: ".$e->getMessage(),
            ], 502);
        }
    }

    /**
     * Create (or link SSO) selected users fetched from app.damaijaya.my.id into TEBAR.
     */
    public function importFromErp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'users' => ['required', 'array', 'min:1'],
            'users.*.erp_id' => ['nullable', 'string', 'max:120'],
            'users.*.name' => ['required', 'string', 'min:1', 'max:120'],
            'users.*.email' => ['required', 'email', 'max:255'],
            'users.*.role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_USER])],
        ]);

        $res = DB::transaction(function () use ($validated): array {
            $createdCount = 0;
            $linkedCount = 0;
            $createdUsers = [];

            foreach ($validated['users'] as $item) {
                $email = strtolower(trim((string) $item['email']));
                $name = trim((string) $item['name']);
                $erpId = trim((string) ($item['erp_id'] ?? ''));
                $role = (string) $item['role'];

                $existing = null;
                if ($erpId !== '') {
                    $existing = User::query()
                        ->where('sso_provider', 'damaijaya')
                        ->where('sso_id', $erpId)
                        ->first();
                }
                if (! $existing) {
                    $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
                }

                if ($existing) {
                    $updates = [];
                    if ($erpId !== '' && empty($existing->sso_id)) {
                        $updates['sso_provider'] = 'damaijaya';
                        $updates['sso_id'] = $erpId;
                    }
                    if ($existing->email_verified_at === null) {
                        $updates['email_verified_at'] = now();
                    }
                    if ($updates !== []) {
                        $existing->update($updates);
                    }
                    $linkedCount++;
                    continue;
                }

                $newUser = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make(Str::random(40)),
                    'role' => $role,
                    'sso_provider' => 'damaijaya',
                    'sso_id' => $erpId !== '' ? $erpId : null,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);

                $createdCount++;
                $createdUsers[] = [
                    'id' => $newUser->id,
                    'name' => $newUser->name,
                    'email' => $newUser->email,
                    'role' => $newUser->role,
                ];
            }

            return [
                'created_count' => $createdCount,
                'linked_count' => $linkedCount,
                'created_users' => $createdUsers,
            ];
        });

        $parts = [];
        if ($res['created_count'] > 0) {
            $parts[] = "{$res['created_count']} user baru dibuat (siap login via SSO Damai Jaya)";
        }
        if ($res['linked_count'] > 0) {
            $parts[] = "{$res['linked_count']} user sudah terdaftar (tautan SSO disinkronkan)";
        }

        return response()->json([
            'ok' => true,
            'message' => implode(' · ', $parts) ?: 'Tidak ada perubahan.',
            'created_count' => $res['created_count'],
            'linked_count' => $res['linked_count'],
            'created_users' => $res['created_users'],
        ], $res['created_count'] > 0 ? 201 : 200);
    }
}
