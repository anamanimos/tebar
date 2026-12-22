<?php

namespace App\Console\Commands;

use App\Models\LocalDraft;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PDO;

class MigrateSqliteToMysqlCommand extends Command
{
    protected $signature = 'tebar:migrate-sqlite
        {--path= : Path ke file SQLite sumber (default: database/database.sqlite)}
        {--admin-email=admin@tebar.local : Email Admin default untuk pemilik data awal}
        {--admin-name=Admin Tebar : Nama Admin default}
        {--admin-password=admin12345 : Password Admin default jika akun belum ada}';

    protected $description = 'Migrasi data settings, workspaces, media_assets, dan local_drafts dari SQLite ke database aktif (MySQL) serta membuat akun Admin default.';

    public function handle(): int
    {
        $sqlitePath = $this->option('path') ?: database_path('database.sqlite');
        $adminEmail = strtolower(trim((string) $this->option('admin-email')));
        $adminName = trim((string) $this->option('admin-name')) ?: 'Admin Tebar';
        $adminPassword = (string) $this->option('admin-password');

        $admin = User::query()->where('role', User::ROLE_ADMIN)->orderBy('id')->first();
        if (! $admin) {
            $admin = User::query()->where('email', $adminEmail)->first();
        }
        if (! $admin) {
            $admin = User::query()->create([
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => Hash::make($adminPassword),
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
            $this->info("Akun Admin dibuat: {$admin->email}");
        } else {
            if ($admin->role !== User::ROLE_ADMIN) {
                $admin->update(['role' => User::ROLE_ADMIN, 'is_active' => true]);
            }
            $this->info("Menggunakan akun Admin: {$admin->email} (ID {$admin->id})");
        }

        if (! is_file($sqlitePath)) {
            $this->warn("File SQLite tidak ditemukan di {$sqlitePath}; hanya seed Admin yang dijalankan.");

            return self::SUCCESS;
        }

        $pdo = new PDO('sqlite:'.$sqlitePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);

        // 1. Settings
        $settingsCopied = 0;
        if (in_array('settings', $tables, true)) {
            $rows = $pdo->query('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $k = trim((string) ($row['key'] ?? ''));
                if ($k === '') {
                    continue;
                }
                Setting::query()->updateOrCreate(
                    ['user_id' => $admin->id, 'key' => $k],
                    ['value' => (string) ($row['value'] ?? '')]
                );
                $settingsCopied++;
            }
        }

        // 2. Workspaces
        $workspacesCopied = 0;
        if (in_array('workspaces', $tables, true)) {
            $rows = $pdo->query('SELECT id, name, external_id, is_default, created_at, updated_at FROM workspaces')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $wsId = (string) ($row['id'] ?? '');
                if ($wsId === '') {
                    continue;
                }
                Workspace::query()->updateOrCreate(
                    ['id' => $wsId],
                    [
                        'owner_id' => $admin->id,
                        'name' => (string) ($row['name'] ?? 'Workspace'),
                        'external_id' => $row['external_id'] ?? null,
                        'is_default' => ! empty($row['is_default']),
                        'source' => 'local',
                    ]
                );
                $workspacesCopied++;
            }
        }

        // 3. Media Assets
        $mediaCopied = 0;
        if (in_array('media_assets', $tables, true)) {
            $cols = array_flip($pdo->query('PRAGMA table_info(media_assets)')->fetchAll(PDO::FETCH_COLUMN, 1));
            $rows = $pdo->query('SELECT * FROM media_assets ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $exists = MediaAsset::query()
                    ->where('stored_file', (string) ($row['stored_file'] ?? ''))
                    ->where('disk_path', (string) ($row['disk_path'] ?? ''))
                    ->first();
                if ($exists) {
                    if ($exists->user_id === null) {
                        $exists->update(['user_id' => $admin->id]);
                    }
                    continue;
                }

                $usages = [];
                if (! empty($row['usages'])) {
                    $decoded = json_decode((string) $row['usages'], true);
                    if (is_array($decoded)) {
                        $usages = $decoded;
                    }
                }

                DB::table('media_assets')->insert([
                    'user_id' => $admin->id,
                    'workspace_id' => null,
                    'asset_id' => $row['asset_id'] ?? null,
                    'stored_file' => (string) ($row['stored_file'] ?? ''),
                    'disk_path' => (string) ($row['disk_path'] ?? ''),
                    'original_name' => $row['original_name'] ?? null,
                    'renamed_name' => $row['renamed_name'] ?? null,
                    'mime_type' => (string) ($row['mime_type'] ?? 'image/png'),
                    'file_size' => (int) ($row['file_size'] ?? 0),
                    'width' => isset($row['width']) ? (int) $row['width'] : null,
                    'height' => isset($row['height']) ? (int) $row['height'] : null,
                    'source_type' => (string) ($row['source_type'] ?? 'manual_single'),
                    'storage_driver' => isset($cols['storage_driver']) ? (string) ($row['storage_driver'] ?? 'local') : 'local',
                    'telegram_file_id' => isset($cols['telegram_file_id']) ? ($row['telegram_file_id'] ?? null) : null,
                    'telegram_message_id' => isset($cols['telegram_message_id']) && $row['telegram_message_id'] !== null ? (int) $row['telegram_message_id'] : null,
                    'telegram_chat_id' => isset($cols['telegram_chat_id']) ? ($row['telegram_chat_id'] ?? null) : null,
                    'tebar_media_id' => $row['tebar_media_id'] ?? null,
                    'usages' => json_encode($usages, JSON_UNESCAPED_UNICODE),
                    'created_at' => $row['created_at'] ?? now(),
                    'updated_at' => $row['updated_at'] ?? now(),
                ]);
                $mediaCopied++;
            }
        }

        // 4. Local Drafts
        $draftsCopied = 0;
        if (in_array('local_drafts', $tables, true)) {
            $rows = $pdo->query('SELECT * FROM local_drafts ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $exists = LocalDraft::query()
                    ->where('kind', (string) ($row['kind'] ?? 'single'))
                    ->where('title', (string) ($row['title'] ?? ''))
                    ->exists();
                if ($exists) {
                    continue;
                }

                DB::table('local_drafts')->insert([
                    'user_id' => $admin->id,
                    'kind' => (string) ($row['kind'] ?? 'single'),
                    'profile_id' => $row['profile_id'] ?? null,
                    'title' => (string) ($row['title'] ?? 'Draft'),
                    'items_count' => (int) ($row['items_count'] ?? 1),
                    'payload' => (string) ($row['payload'] ?? '{}'),
                    'created_at' => $row['created_at'] ?? now(),
                    'updated_at' => $row['updated_at'] ?? now(),
                ]);
                $draftsCopied++;
            }
        }

        $this->info("Migrasi SQLite -> MySQL selesai: settings={$settingsCopied}, workspaces={$workspacesCopied}, media_assets={$mediaCopied}, local_drafts={$draftsCopied}");

        return self::SUCCESS;
    }
}
