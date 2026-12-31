<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UserApiKey extends Model
{
    /**
     * All supported API v1 scopes with human-readable metadata.
     *
     * @var array<string, array{label: string, description: string, admin_only?: bool}>
     */
    public const SCOPES = [
        '*' => [
            'label' => 'Full Access (Semua Fitur)',
            'description' => 'Akses penuh ke seluruh modul API sesuai hak akses akun & workspace user.',
        ],
        'workspaces' => [
            'label' => 'Workspaces',
            'description' => 'Lihat, buat, ubah, hapus workspace dan kelola anggota.',
        ],
        'accounts' => [
            'label' => 'Akun, Instagram & WhatsApp',
            'description' => 'Daftar akun, sesi Aiograpi, sync/proxy IG, GOWA WhatsApp, newsletter & invite.',
        ],
        'posts' => [
            'label' => 'Posts & Jadwal',
            'description' => 'Lihat, buat/jadwalkan, ubah, batalkan, duplikasi, bulk cancel/schedule, recurring & upload media.',
        ],
        'bulk' => [
            'label' => 'Bulk Post & Draft',
            'description' => 'Kelola draft lokal, generate caption AI, publish item bulk & canvas link.',
        ],
        'gallery' => [
            'label' => 'Galeri Media',
            'description' => 'List media, upload gambar/video, preview & hapus aset galeri.',
        ],
        'ideas' => [
            'label' => 'Ide Konten (Kanban)',
            'description' => 'Kelola kolom papan ide, kartu ide & pindah status.',
        ],
        'inbox' => [
            'label' => 'WhatsApp Inbox',
            'description' => 'Baca daftar percakapan, detail pesan, balas pesan & ubah status chat.',
        ],
        'contacts' => [
            'label' => 'Kontak',
            'description' => 'CRUD kontak WhatsApp/CRM, hapus massal & import.',
        ],
        'templates' => [
            'label' => 'Template WhatsApp',
            'description' => 'CRUD template pesan variasi spintax & roll variasi.',
        ],
        'agents' => [
            'label' => 'AI Agent & Knowledge',
            'description' => 'CRUD AI agent, knowledge base, generate instruksi & test chat.',
        ],
        'automations' => [
            'label' => 'Automations & IG DM',
            'description' => 'Profil bisnis, rule auto-like/follow, target grouping, AI filter & kampanye IG DM.',
        ],
        'statistics' => [
            'label' => 'Statistik Instagram',
            'description' => 'Data statistik follower/engagement, sync Aiograpi & story viewers.',
        ],
        'logs' => [
            'label' => 'Log Aktivitas',
            'description' => 'Lihat riwayat log aktivitas & alert sesi Instagram.',
        ],
        'menus' => [
            'label' => 'Companion Menus',
            'description' => 'Baca JSON menu pendamping dan kelola susunan menu (Admin).',
        ],
        'admin' => [
            'label' => 'Administrator',
            'description' => 'Kelola user, pengaturan sistem, AI provider & media Claude MCP (khusus role Admin).',
            'admin_only' => true,
        ],
    ];

    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'token_prefix',
        'scopes',
        'default_workspace_id',
        'is_active',
        'last_used_at',
        'last_used_ip',
        'expires_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'scopes' => 'array',
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public static function tableReady(): bool
    {
        return Schema::hasTable('user_api_keys');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a new API key for the given user. Plain token is returned once and never stored.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{model: self, plain_key: string}
     */
    public static function issue(User $user, array $attributes): array
    {
        $plainKey = 'tbr_live_'.Str::random(40);
        $scopes = self::normalizeScopes($attributes['scopes'] ?? ['*'], $user);

        $model = self::query()->create([
            'user_id' => $user->id,
            'name' => trim((string) ($attributes['name'] ?? 'API Key')),
            'token_hash' => hash('sha256', $plainKey),
            'token_prefix' => substr($plainKey, 0, 16),
            'scopes' => $scopes,
            'default_workspace_id' => isset($attributes['default_workspace_id']) && trim((string) $attributes['default_workspace_id']) !== ''
                ? trim((string) $attributes['default_workspace_id'])
                : null,
            'is_active' => (bool) ($attributes['is_active'] ?? true),
            'expires_at' => $attributes['expires_at'] ?? null,
        ]);

        return [
            'model' => $model,
            'plain_key' => $plainKey,
        ];
    }

    /**
     * Normalize requested scopes into validated unique scope strings.
     *
     * @param  array<int, string>|string|null  $rawScopes
     * @return array<int, string>
     */
    public static function normalizeScopes(array|string|null $rawScopes, ?User $user = null): array
    {
        $items = is_array($rawScopes)
            ? $rawScopes
            : array_filter(array_map('trim', explode(',', (string) $rawScopes)));

        $validKeys = array_keys(self::SCOPES);
        $isAdmin = $user && $user->isAdmin();
        $cleaned = [];

        foreach ($items as $item) {
            $scope = trim((string) $item);
            if (! in_array($scope, $validKeys, true)) {
                continue;
            }
            if (($scope === 'admin') && ! $isAdmin) {
                continue;
            }
            if ($scope === '*') {
                return ['*'];
            }
            $cleaned[] = $scope;
        }

        $cleaned = array_values(array_unique($cleaned));

        return $cleaned !== [] ? $cleaned : ['*'];
    }

    public static function authenticatePlainKey(?string $plainKey): ?self
    {
        $raw = trim((string) $plainKey);
        if ($raw === '' || ! self::tableReady()) {
            return null;
        }

        $record = self::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $raw))
            ->first();

        if (! $record || ! $record->is_active || $record->isExpired()) {
            return null;
        }

        if (! $record->user || ! $record->user->is_active) {
            return null;
        }

        return $record;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function allowsScope(?string $scope): bool
    {
        if ($scope === null || $scope === '') {
            return true;
        }

        $scopes = is_array($this->scopes) ? $this->scopes : ['*'];
        if ($scopes === [] || in_array('*', $scopes, true)) {
            return true;
        }

        return in_array($scope, $scopes, true);
    }

    public function touchUsage(?string $ip = null): void
    {
        if ($this->last_used_at !== null && $this->last_used_at->gt(now()->subSeconds(60))) {
            return;
        }

        $this->forceFill([
            'last_used_at' => now(),
            'last_used_ip' => $ip ? substr($ip, 0, 45) : $this->last_used_ip,
        ])->saveQuietly();
    }
}
