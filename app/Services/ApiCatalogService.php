<?php

namespace App\Services;

use App\Models\UserApiKey;

class ApiCatalogService
{
    /**
     * Full structured reference catalog of all TEBAR API v1 modules and endpoints.
     *
     * @return array<int, array<string, mixed>>
     */
    public function groups(bool $includeAdmin = true): array
    {
        $groups = [
            [
                'id' => 'core',
                'title' => '1. Profil Key, Schema & Ringkasan Beranda',
                'scope' => '*',
                'description' => 'Cek identitas pemilik API Key, workspace yang dapat diakses, ringkasan dashboard, dan daftar skema endpoint.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/me',
                        'summary' => 'Info user, detail API Key, workspace aktif, dan daftar workspace.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/dashboard',
                        'summary' => 'Ringkasan beranda: jumlah akun aktif/nonaktif, log terbaru, jadwal berulang aktif.',
                        'params' => ['refresh' => 'boolean (opsional)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/schema',
                        'summary' => 'Ambil skema lengkap katalog API v1 dalam format JSON.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                ],
            ],
            [
                'id' => 'workspaces',
                'title' => '2. Workspaces & Anggota',
                'scope' => 'workspaces',
                'description' => 'Kelola workspace, profil bisnis workspace, pindah akun antar workspace, serta anggota tim.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/workspaces',
                        'summary' => 'Daftar seluruh workspace yang bisa diakses API Key ini.',
                        'params' => ['refresh' => 'boolean (opsional)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/workspaces',
                        'summary' => 'Buat workspace baru.',
                        'params' => ['name' => 'string (wajib)', 'external_id' => 'string (opsional)'],
                        'sample_body' => ['name' => 'Toko Cabang Surabaya'],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/workspaces/{id}',
                        'summary' => 'Ubah nama workspace dan detail profil bisnis (Owner/Admin).',
                        'params' => ['name' => 'string (wajib)', 'business_name' => 'string', 'industry' => 'string', 'business_description' => 'string'],
                        'sample_body' => ['name' => 'Seragam Malang', 'industry' => 'Konveksi & Garment'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/workspaces/{id}',
                        'summary' => 'Hapus workspace (Owner/Admin).',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/workspaces/move-account/{accountId}',
                        'summary' => 'Pindahkan akun Tebar ke workspace lain.',
                        'params' => ['profile_id' => 'string ID workspace tujuan (wajib)'],
                        'sample_body' => ['profile_id' => 'ws-target-id'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/workspaces/{id}/members',
                        'summary' => 'Daftar anggota dan kandidat user untuk workspace tertentu.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/workspaces/{id}/members',
                        'summary' => 'Tambah anggota ke workspace berdasarkan email atau user_id.',
                        'params' => ['email' => 'string', 'role' => 'employee|owner'],
                        'sample_body' => ['email' => 'staff@contoh.id', 'role' => 'employee'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/workspaces/{id}/members/{userId}',
                        'summary' => 'Keluarkan anggota dari workspace.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                ],
            ],
            [
                'id' => 'accounts',
                'title' => '3. Akun Terhubung, Instagram (Aiograpi) & WhatsApp (GOWA)',
                'scope' => 'accounts',
                'description' => 'Daftar akun sosial media terhubung, koneksi sesi Instagram Aiograpi (login ulang, sync, proxy, export), dan WhatsApp GOWA.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/accounts',
                        'summary' => 'Daftar akun terhubung di workspace aktif (Tebar API + Aiograpi + WhatsApp).',
                        'params' => ['refresh' => 'boolean'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/instagram/sessions',
                        'summary' => 'Daftar sesi Aiograpi tersimpan di server beserta status tautan workspace.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/instagram/browser-login/ticket',
                        'summary' => 'Buat tiket WebSocket Browser Login Instagram (isi session_name untuk login ulang sesi lama).',
                        'params' => ['session_name' => 'string (opsional)', 'proxy' => 'string (opsional)'],
                        'sample_body' => ['session_name' => 'ig_uah9pbna'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/instagram/connect',
                        'summary' => 'Hubungkan/login ulang IG via sessionid, browser_ticket, session_json, credentials, atau server_session.',
                        'params' => ['mode' => 'sessionid|session_json|credentials|server_session|browser_ticket'],
                        'sample_body' => ['mode' => 'sessionid', 'sessionid' => '40145064455%3A...', 'session_name' => 'ig_uah9pbna'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/instagram/{connectionId}/sync',
                        'summary' => 'Sinkronkan validitas sesi Instagram ke Aiograpi.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/instagram/{connectionId}/proxy',
                        'summary' => 'Ubah proxy residential/mobile pada koneksi Instagram.',
                        'params' => ['proxy' => 'string URL proxy atau kosong untuk hapus'],
                        'sample_body' => ['proxy' => 'http://user:pass@ip:port'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/instagram/{connectionId}/export',
                        'summary' => 'Export session JSON koneksi Instagram.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/instagram/{connectionId}/link-tebar',
                        'summary' => 'Tautkan atau lepas tautan akun Tebar API pada koneksi Instagram.',
                        'params' => ['tebar_account_id' => 'string|null', 'tebar_username' => 'string|null'],
                        'sample_body' => ['tebar_account_id' => 'acc-id', 'tebar_username' => 'username_ig'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/instagram/{connectionId}/move',
                        'summary' => 'Pindahkan koneksi Instagram ke workspace lain.',
                        'params' => ['workspace_id' => 'string'],
                        'sample_body' => ['workspace_id' => 'ws-target'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/instagram/{connectionId}',
                        'summary' => 'Putuskan & hapus koneksi Instagram.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/whatsapp/connect',
                        'summary' => 'Mulai koneksi WhatsApp baru via GOWA (QR / pairing code).',
                        'params' => ['display_name' => 'string'],
                        'sample_body' => ['display_name' => 'CS Utama'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/whatsapp/gowa-devices',
                        'summary' => 'Daftar device GOWA aktif yang tersedia untuk ditautkan.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/whatsapp/attach-existing',
                        'summary' => 'Tautkan device GOWA yang sudah login ke workspace.',
                        'params' => ['device_id' => 'string'],
                        'sample_body' => ['device_id' => '628123456789'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/whatsapp/{connectionId}/qr',
                        'summary' => 'Refresh QR Code koneksi WhatsApp.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/whatsapp/{connectionId}/pair',
                        'summary' => 'Minta kode pairing telepon WhatsApp.',
                        'params' => ['phone' => 'string (628...)'],
                        'sample_body' => ['phone' => '6281234567890'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/whatsapp/{connectionId}/status',
                        'summary' => 'Cek status koneksi WhatsApp.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/whatsapp/{connectionId}/move',
                        'summary' => 'Pindahkan koneksi WhatsApp ke workspace lain.',
                        'params' => ['workspace_id' => 'string'],
                        'sample_body' => ['workspace_id' => 'ws-target'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/whatsapp/{connectionId}',
                        'summary' => 'Putuskan koneksi WhatsApp.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/whatsapp/newsletters/available',
                        'summary' => 'Ambil daftar Saluran/Newsletter WhatsApp yang diikuti.',
                        'params' => ['connection_id' => 'integer (opsional)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/whatsapp/newsletters',
                        'summary' => 'Simpan Saluran/Newsletter WhatsApp agar bisa dipakai posting.',
                        'params' => ['connection_id' => 'integer', 'jid' => 'string', 'name' => 'string'],
                        'sample_body' => ['connection_id' => 1, 'jid' => '120363000@newsletter', 'name' => 'Info Promo'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/whatsapp/newsletters/{newsletterId}',
                        'summary' => 'Hapus Saluran/Newsletter WhatsApp tersimpan.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/connect-invites',
                        'summary' => 'Buat tautan undangan publik untuk scan QR WhatsApp jarak jauh.',
                        'params' => ['display_name' => 'string (opsional)'],
                        'sample_body' => ['display_name' => 'Device CS Cabang'],
                    ],
                ],
            ],
            [
                'id' => 'posts',
                'title' => '4. Posts, Media Upload & Jadwal Berulang',
                'scope' => 'posts',
                'description' => 'Lihat daftar post, buat/jadwalkan post tunggal/multi-akun, ubah, batalkan, duplikasi, bulk cancel/schedule, serta jadwal berulang (Story/WA Status).',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/posts',
                        'summary' => 'Daftar post di workspace aktif.',
                        'params' => ['status' => 'all|published|scheduled|draft|failed', 'refresh' => 'boolean'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/posts',
                        'summary' => 'Buat/jadwalkan post baru ke Instagram, WA Status, TikTok, Threads, YouTube, Facebook, Pinterest, dll.',
                        'params' => ['mode' => 'now|schedule|recurring', 'content' => 'string', 'accounts' => 'array ID akun', 'scheduled_for' => 'ISO datetime (jika schedule)'],
                        'sample_body' => [
                            'mode' => 'now',
                            'content' => 'Promo spesial hari ini! Hubungi kami sekarang.',
                            'accounts' => ['acc_id_1'],
                        ],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/posts/{id}',
                        'summary' => 'Perbarui konten atau jadwal post.',
                        'params' => ['content' => 'string', 'scheduled_for' => 'ISO datetime'],
                        'sample_body' => ['content' => 'Update caption terbaru', 'scheduled_for' => '2026-12-31T18:00:00+07:00'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/posts/{id}',
                        'summary' => 'Hapus/batalkan post atau jadwal.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/posts/bulk-cancel',
                        'summary' => 'Batalkan banyak post terjadwal sekaligus.',
                        'params' => ['post_ids' => 'array string ID post'],
                        'sample_body' => ['post_ids' => ['post_1', 'post_2']],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/posts/bulk-schedule',
                        'summary' => 'Jadwalkan ulang banyak post terjadwal secara bertahap.',
                        'params' => ['posts' => 'array {id, scheduled_for} atau post_ids + start_at + interval_minutes'],
                        'sample_body' => ['post_ids' => ['post_1', 'post_2'], 'start_at' => '2027-01-01T09:00:00+07:00', 'interval_minutes' => 120],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/posts/duplicate',
                        'summary' => 'Duplikasi post lama ke akun/jadwal baru.',
                        'params' => ['post_id' => 'string'],
                        'sample_body' => ['post_id' => 'post_1'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/posts/recurring',
                        'summary' => 'Daftar jadwal berulang (WA Status / IG Story).',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/posts/recurring/{scheduleId}/toggle',
                        'summary' => 'Jeda atau aktifkan kembali jadwal berulang.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/posts/recurring/{scheduleId}',
                        'summary' => 'Hapus jadwal berulang.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/accounts/{accountId}/pinterest-boards',
                        'summary' => 'Daftar board Pinterest untuk akun tertentu.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/media/upload',
                        'summary' => 'Upload file media (multipart form-data field `file`) untuk dilampirkan ke post.',
                        'params' => ['file' => 'binary file (multipart/form-data)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/media/upload-from-gallery',
                        'summary' => 'Pilih aset dari Galeri TEBAR agar siap dipakai di payload `/posts`.',
                        'params' => ['media_asset_id' => 'integer'],
                        'sample_body' => ['media_asset_id' => 1],
                    ],
                ],
            ],
            [
                'id' => 'bulk',
                'title' => '5. Bulk Post, Draft Lokal & Canvas',
                'scope' => 'bulk',
                'description' => 'Kelola draft post tunggal/bulk, parse spreadsheet, generate AI item, publish bulk item, verifikasi media & buat tautan Gemini Canvas.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/drafts',
                        'summary' => 'Daftar draft lokal workspace.',
                        'params' => ['kind' => 'single|bulk (opsional)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/drafts',
                        'summary' => 'Simpan atau perbarui draft lokal.',
                        'params' => ['kind' => 'single|bulk', 'title' => 'string', 'payload' => 'object'],
                        'sample_body' => ['kind' => 'bulk', 'title' => 'Draft API', 'payload' => ['batch_items' => []]],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/drafts/{draftId}',
                        'summary' => 'Detail isi draft lokal.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/drafts/{draftId}',
                        'summary' => 'Hapus draft lokal.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/bulk-posts/ai-config',
                        'summary' => 'Simpan konfigurasi AI bulk post sementara.',
                        'params' => ['provider' => 'openai|cloudflare|gemini'],
                        'sample_body' => ['provider' => 'openai'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/bulk-posts/parse-excel',
                        'summary' => 'Parse file CSV/XLSX bulk post (multipart field `file`).',
                        'params' => ['file' => 'binary spreadsheet'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/bulk-posts/use-gallery-images',
                        'summary' => 'Terapkan gambar dari Galeri ke item-item bulk.',
                        'params' => ['asset_ids' => 'array integer'],
                        'sample_body' => ['asset_ids' => [1, 2, 3]],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/bulk-posts/verify-media',
                        'summary' => 'Verifikasi apakah media_asset_ids di draft masih tersedia di Galeri.',
                        'params' => ['media_asset_ids' => 'array integer'],
                        'sample_body' => ['media_asset_ids' => [1, 2]],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/bulk-posts/canvas-link',
                        'summary' => 'Buat tautan & token upload untuk Gemini Canvas.',
                        'params' => ['draft_id' => 'integer'],
                        'sample_body' => ['draft_id' => 1],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/bulk-posts/generate-item',
                        'summary' => 'Generate teks AI (judul, artikel, hashtag) untuk satu item bulk.',
                        'params' => ['keyword' => 'string', 'prompt' => 'string'],
                        'sample_body' => ['keyword' => 'Seragam Batik Sekolah', 'prompt' => 'Buat caption promosi singkat'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/bulk-posts/publish-item',
                        'summary' => 'Terbitkan atau jadwalkan satu item bulk ke akun target.',
                        'params' => ['account_id' => 'string', 'content' => 'string', 'scheduled_for' => 'ISO datetime'],
                        'sample_body' => null,
                    ],
                ],
            ],
            [
                'id' => 'gallery',
                'title' => '6. Galeri Media',
                'scope' => 'gallery',
                'description' => 'Kelola aset gambar & video di Galeri workspace (daftar, upload file, preview binary, hapus satuan/massal).',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/gallery',
                        'summary' => 'Daftar media aset di galeri (mendukung filter pencarian, jenis, & status terpakai).',
                        'params' => ['q' => 'string', 'kind' => 'all|image|video', 'usage' => 'all|used|unused'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/gallery/upload',
                        'summary' => 'Upload 1 atau banyak media ke Galeri (multipart field `files[]` atau `file`).',
                        'params' => ['files[]' => 'binary files', 'retention_days' => 'integer (opsional)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/gallery/{mediaAssetId}/preview',
                        'summary' => 'Ambil file gambar/video mentah dari Galeri.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/gallery/{mediaAssetId}',
                        'summary' => 'Hapus satu aset media dari Galeri.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/gallery/bulk',
                        'summary' => 'Hapus banyak aset media sekaligus.',
                        'params' => ['ids' => 'array integer'],
                        'sample_body' => ['ids' => [10, 11]],
                    ],
                ],
            ],
            [
                'id' => 'ideas',
                'title' => '7. Ide Konten (Kanban Board)',
                'scope' => 'ideas',
                'description' => 'Kelola papan ide konten: kolom status, kartu ide, lampiran media, dan pindah kolom.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/ideas',
                        'summary' => 'Ambil seluruh kolom dan kartu ide konten pada workspace aktif.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/ideas/columns',
                        'summary' => 'Tambah kolom papan ide baru.',
                        'params' => ['name' => 'string'],
                        'sample_body' => ['name' => 'Siap Review'],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/ideas/columns/{columnId}',
                        'summary' => 'Ubah nama kolom ide.',
                        'params' => ['name' => 'string'],
                        'sample_body' => ['name' => 'Revisi'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/ideas/columns/{columnId}',
                        'summary' => 'Hapus kolom ide.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/ideas',
                        'summary' => 'Buat kartu ide konten baru.',
                        'params' => ['column_id' => 'integer (opsional)', 'content' => 'string (wajib)', 'media_asset_ids' => 'array integer (opsional)'],
                        'sample_body' => ['content' => 'Ide Reels: Behind the scenes produksi seragam'],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/ideas/{ideaId}',
                        'summary' => 'Perbarui isi kartu ide atau lampiran media.',
                        'params' => ['content' => 'string', 'media_asset_ids' => 'array integer'],
                        'sample_body' => ['content' => 'Update isi ide konten'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/ideas/{ideaId}/move',
                        'summary' => 'Pindahkan ide ke kolom atau urutan lain.',
                        'params' => ['column_id' => 'integer (wajib)', 'sort_order' => 'integer (opsional)'],
                        'sample_body' => ['column_id' => 2, 'sort_order' => 0],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/ideas/{ideaId}',
                        'summary' => 'Hapus kartu ide.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                ],
            ],
            [
                'id' => 'inbox_contacts_templates',
                'title' => '8. WhatsApp Inbox, Kontak & Template',
                'scope' => 'inbox',
                'description' => 'Kelola percakapan WhatsApp masuk, daftar kontak CRM, dan template variasi pesan WhatsApp (gunakan scope `inbox`, `contacts`, `templates`).',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/inbox/conversations',
                        'scope' => 'inbox',
                        'summary' => 'Daftar percakapan WhatsApp Inbox.',
                        'params' => ['status' => 'open|needs_human|resolved|all', 'q' => 'string', 'refresh' => 'boolean'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/inbox/conversations/{conversationId}',
                        'scope' => 'inbox',
                        'summary' => 'Detail percakapan & riwayat pesan.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/inbox/conversations/{conversationId}/reply',
                        'scope' => 'inbox',
                        'summary' => 'Kirim balasan ke chat WhatsApp.',
                        'params' => ['message' => 'string (wajib)'],
                        'sample_body' => ['message' => 'Halo kak, ada yang bisa dibantu?'],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/inbox/conversations/{conversationId}/status',
                        'scope' => 'inbox',
                        'summary' => 'Ubah status percakapan (`open`, `needs_human`, `resolved`).',
                        'params' => ['status' => 'open|needs_human|resolved'],
                        'sample_body' => ['status' => 'resolved'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/contacts',
                        'scope' => 'contacts',
                        'summary' => 'Daftar kontak tersimpan pada workspace aktif.',
                        'params' => ['q' => 'string (cari nama/telepon/email)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/contacts',
                        'scope' => 'contacts',
                        'summary' => 'Tambah kontak baru.',
                        'params' => ['name' => 'string (wajib)', 'phone' => 'string', 'email' => 'string', 'tags' => 'string'],
                        'sample_body' => ['name' => 'Budi Santoso', 'phone' => '6281234567890', 'tags' => 'lead,sekolah'],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/contacts/{contactId}',
                        'scope' => 'contacts',
                        'summary' => 'Perbarui data kontak.',
                        'params' => ['name' => 'string (wajib)', 'phone' => 'string'],
                        'sample_body' => ['name' => 'Budi Santoso VIP', 'phone' => '6281234567890'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/contacts/{contactId}',
                        'scope' => 'contacts',
                        'summary' => 'Hapus satu kontak.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/contacts/bulk-destroy',
                        'scope' => 'contacts',
                        'summary' => 'Hapus banyak kontak sekaligus.',
                        'params' => ['ids' => 'array integer'],
                        'sample_body' => ['ids' => [1, 2]],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/contacts/import',
                        'scope' => 'contacts',
                        'summary' => 'Import kontak dari file CSV/XLSX (multipart field `file`).',
                        'params' => ['file' => 'binary CSV/XLSX'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/templates',
                        'scope' => 'templates',
                        'summary' => 'Daftar template WhatsApp.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/templates',
                        'scope' => 'templates',
                        'summary' => 'Buat template WhatsApp baru beserta daftar variannya.',
                        'params' => ['name' => 'string (wajib)', 'variants' => 'array string (min 1)', 'is_active' => 'boolean'],
                        'sample_body' => ['name' => 'Follow Up Penawaran', 'variants' => ['Halo {nama}, kami siap bantu.', 'Hai {nama}, ada promo minggu ini.']],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/templates/{templateId}',
                        'scope' => 'templates',
                        'summary' => 'Ubah template WhatsApp.',
                        'params' => ['name' => 'string', 'variants' => 'array string'],
                        'sample_body' => ['name' => 'Follow Up v2', 'variants' => ['Halo {nama}!']],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/templates/{templateId}',
                        'scope' => 'templates',
                        'summary' => 'Hapus template WhatsApp.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/templates/{templateId}/roll',
                        'scope' => 'templates',
                        'summary' => 'Ambil variasi template berikutnya beserta substitusi variabel.',
                        'params' => ['vars' => 'object key-value'],
                        'sample_body' => ['vars' => ['nama' => 'Budi']],
                    ],
                ],
            ],
            [
                'id' => 'agents',
                'title' => '9. AI Agent & Knowledge Base',
                'scope' => 'agents',
                'description' => 'Kelola AI Agent CS WhatsApp, dokumen knowledge base, generate instruksi otomatis, dan test simulasi percakapan.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/agents',
                        'summary' => 'Daftar AI Agent beserta jumlah eksekusi hari ini.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/agents',
                        'summary' => 'Buat AI Agent baru.',
                        'params' => ['name' => 'string (wajib)'],
                        'sample_body' => ['name' => 'CS Seragam Malang'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/agents/{agentId}',
                        'summary' => 'Detail konfigurasi AI Agent & riwayat run terbaru.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/agents/{agentId}',
                        'summary' => 'Perbarui instruksi, model, status aktif, atau koneksi WA Agent.',
                        'params' => ['name' => 'string', 'is_active' => 'boolean', 'instructions' => 'string'],
                        'sample_body' => ['is_active' => true, 'instructions' => 'Jawab ramah sebagai CS Seragam Malang.'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/agents/{agentId}',
                        'summary' => 'Hapus AI Agent.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/agents/{agentId}/test',
                        'summary' => 'Simulasikan chat dengan AI Agent.',
                        'params' => ['message' => 'string (wajib)'],
                        'sample_body' => ['message' => 'Harga kemeja kerja minimal order berapa?'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/agents/generate-instructions',
                        'summary' => 'Generate system prompt/instruksi Agent menggunakan AI.',
                        'params' => ['prompt' => 'string (deskripsi bisnis)'],
                        'sample_body' => ['prompt' => 'Konveksi seragam sekolah dan kantor di Malang'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/agents/knowledge',
                        'summary' => 'Daftar item Knowledge Base di workspace aktif.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/agents/knowledge',
                        'summary' => 'Tambah item Knowledge Base (teks, URL, atau file).',
                        'params' => ['title' => 'string', 'content' => 'string'],
                        'sample_body' => ['title' => 'Daftar Harga 2027', 'content' => 'Minimal order 24 pcs...'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/agents/knowledge/{itemId}',
                        'summary' => 'Hapus item Knowledge Base.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                ],
            ],
            [
                'id' => 'automations',
                'title' => '10. Automations, IG Growth & IG DM Automation',
                'scope' => 'automations',
                'description' => 'Kelola profil bisnis workspace (rekomendasi AI), aturan auto-like/follow/scroll, riset target group IG, AI filter, dan kampanye DM otomatis.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/automations/status',
                        'summary' => 'Status aktif aturan otomatisasi & jumlah aksi berjalan.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/automations/workspace-profile',
                        'summary' => 'Simpan profil bisnis workspace dan minta saran AI target growth.',
                        'params' => ['business_name' => 'string', 'industry' => 'string', 'business_description' => 'string'],
                        'sample_body' => ['business_name' => 'Konveksi Seragam', 'industry' => 'Garment', 'business_description' => 'Produksi seragam sekolah dan instansi'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/automations/instagram/rules',
                        'summary' => 'Simpan & aktifkan rule auto-like / auto-follow / balas komentar / DM.',
                        'params' => ['instagram_connection_id' => 'integer', 'type' => 'string', 'is_enabled' => 'boolean'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/automations/instagram/rules/stop',
                        'summary' => 'Hentikan rule otomatisasi Instagram yang sedang berjalan.',
                        'params' => ['rule_id' => 'integer'],
                        'sample_body' => ['rule_id' => 1],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/dm-automation/stats',
                        'summary' => 'Statistik grup target & kampanye IG DM.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/search',
                        'summary' => 'Cari akun Instagram target berdasarkan kata kunci/hashtag via Aiograpi.',
                        'params' => ['instagram_connection_id' => 'integer', 'query' => 'string'],
                        'sample_body' => ['instagram_connection_id' => 1, 'query' => 'osissma'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/ai-variants',
                        'summary' => 'Generate variasi pesan DM dengan AI.',
                        'params' => ['topic' => 'string'],
                        'sample_body' => ['topic' => 'Penawaran pembuatan seragam panitia acara sekolah'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/dm-automation/targets/groups',
                        'summary' => 'Daftar grup target Instagram.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/targets/groups',
                        'summary' => 'Buat grup target Instagram baru beserta daftar username.',
                        'params' => ['name' => 'string', 'keyword' => 'string', 'items' => 'array'],
                        'sample_body' => ['name' => 'OSIS SMA Malang', 'keyword' => 'osis', 'items' => [['username' => 'osissma1mlg']]],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/dm-automation/targets/groups/{groupId}',
                        'summary' => 'Detail grup target & seluruh akun anggotanya.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/dm-automation/targets/groups/{groupId}',
                        'summary' => 'Ubah nama/catatan grup target.',
                        'params' => ['name' => 'string'],
                        'sample_body' => ['name' => 'OSIS Malang Terkurasi'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/targets/groups/{groupId}/ai-filter',
                        'summary' => 'Jalankan filter relevansi AI terhadap akun-akun dalam grup target.',
                        'params' => ['criteria' => 'string (opsional)'],
                        'sample_body' => ['criteria' => 'Pilih hanya akun resmi sekolah/organisasi'],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/dm-automation/targets/groups/{groupId}',
                        'summary' => 'Hapus grup target Instagram.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/dm-automation/campaigns',
                        'summary' => 'Daftar kampanye IG DM.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/campaigns',
                        'summary' => 'Buat kampanye IG DM baru.',
                        'params' => ['name' => 'string', 'target_group_id' => 'integer', 'instagram_connection_ids' => 'array', 'message_variants' => 'array'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/dm-automation/campaigns/{campaignId}',
                        'summary' => 'Detail status & antrean target kampanye IG DM.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/campaigns/{campaignId}/status',
                        'summary' => 'Ubah status kampanye (`running`, `paused`, `completed`).',
                        'params' => ['status' => 'running|paused'],
                        'sample_body' => ['status' => 'paused'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/campaigns/{campaignId}/targets/{targetId}/send',
                        'summary' => 'Kirim manual satu target dalam kampanye DM.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/dm-automation/campaigns/{campaignId}',
                        'summary' => 'Hapus kampanye IG DM.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/dm-automation/optout',
                        'summary' => 'Tandai / cabut status opt-out username dari DM.',
                        'params' => ['username' => 'string'],
                        'sample_body' => ['username' => 'akun_tidak_mau_dm'],
                    ],
                ],
            ],
            [
                'id' => 'statistics_logs_menus',
                'title' => '11. Statistik IG, Log Aktivitas & Companion Menus',
                'scope' => 'statistics',
                'description' => 'Ambil statistik performa akun IG (`statistics`), riwayat log aktivitas & alert sesi (`logs`), dan susunan menu pendamping (`menus`).',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/statistics',
                        'scope' => 'statistics',
                        'summary' => 'Data metrik statistik Instagram (followers, engagement, top posts, story).',
                        'params' => ['connection_id' => 'integer (opsional)', 'period' => '7d|30d|90d'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/statistics/sync',
                        'scope' => 'statistics',
                        'summary' => 'Tarik ulang statistik terbaru dari Aiograpi.',
                        'params' => ['connection_id' => 'integer (opsional)', 'period' => '7d|30d|90d'],
                        'sample_body' => ['period' => '7d'],
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/statistics/stories/{storyPk}/viewers',
                        'scope' => 'statistics',
                        'summary' => 'Ambil daftar penonton story IG tertentu.',
                        'params' => ['connection_id' => 'integer (wajib)'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/logs',
                        'scope' => 'logs',
                        'summary' => 'Daftar log aktivitas (publish, engagement scroll/like, DM, agent run, alert sesi IG).',
                        'params' => ['category' => 'all|publish|scroll_like|ig_automation|wa_agent|dm_campaign', 'status' => 'all|success|failed|skipped', 'q' => 'string'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/menus',
                        'scope' => 'menus',
                        'summary' => 'Daftar seluruh susunan menu pendamping dalam JSON.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/menus/{slug}',
                        'scope' => 'menus',
                        'summary' => 'Detail JSON susunan menu pendamping berdasarkan slug.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/menus',
                        'scope' => 'menus',
                        'summary' => 'Simpan susunan menu pendamping (khusus Admin).',
                        'params' => ['slug' => 'string', 'name' => 'string', 'items' => 'array'],
                        'sample_body' => ['slug' => 'main-nav', 'name' => 'Menu Utama', 'items' => [['text' => 'Beranda', 'url' => '/', 'children' => []]]],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/menus/{slug}',
                        'scope' => 'menus',
                        'summary' => 'Hapus menu pendamping (khusus Admin).',
                        'params' => [],
                        'sample_body' => null,
                    ],
                ],
            ],
        ];

        if ($includeAdmin) {
            $groups[] = [
                'id' => 'admin',
                'title' => '12. Administrator (User, Pengaturan, AI Providers & Claude MCP)',
                'scope' => 'admin',
                'description' => 'Hanya dapat diakses menggunakan API Key milik user dengan role Admin.',
                'endpoints' => [
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/admin/users',
                        'summary' => 'Daftar user terdaftar di TEBAR.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/users',
                        'summary' => 'Buat user baru.',
                        'params' => ['name' => 'string', 'email' => 'email', 'password' => 'string (min 6)', 'role' => 'admin|user'],
                        'sample_body' => ['name' => 'Staff Baru', 'email' => 'staff2@damaijaya.my.id', 'password' => 'rahasia123', 'role' => 'user'],
                    ],
                    [
                        'method' => 'PATCH',
                        'path' => '/api/v1/admin/users/{userId}',
                        'summary' => 'Ubah role atau status aktif user.',
                        'params' => ['role' => 'admin|user', 'is_active' => 'boolean'],
                        'sample_body' => ['role' => 'user', 'is_active' => true],
                    ],
                    [
                        'method' => 'DELETE',
                        'path' => '/api/v1/admin/users/{userId}',
                        'summary' => 'Hapus user.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/users/erp',
                        'summary' => 'Cari user dari ERP Damai Jaya.',
                        'params' => ['search' => 'string'],
                        'sample_body' => ['search' => 'anam'],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/users/import-erp',
                        'summary' => 'Import user dari ERP Damai Jaya.',
                        'params' => ['users' => 'array user ERP'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/admin/settings',
                        'summary' => 'Ringkasan pengaturan Tebar API, AI Providers, Storage & Aiograpi (kredensial disamarkan).',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/settings/ai/providers',
                        'summary' => 'Tambah AI Provider baru.',
                        'params' => ['name' => 'string', 'driver' => 'string', 'api_key' => 'string'],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/settings/ai/test',
                        'summary' => 'Uji koneksi AI Provider.',
                        'params' => ['ai_provider_id' => 'integer'],
                        'sample_body' => ['ai_provider_id' => 1],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/whatsapp/test',
                        'summary' => 'Uji koneksi server WhatsApp GOWA.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/instagram/test',
                        'summary' => 'Uji koneksi server Aiograpi.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/instagram/alerts/start',
                        'summary' => 'Aktifkan webhook alert sesi Instagram di Aiograpi.',
                        'params' => ['check_interval_minutes' => 'integer'],
                        'sample_body' => ['check_interval_minutes' => 15],
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/instagram/alerts/stop',
                        'summary' => 'Hentikan webhook alert sesi Instagram di Aiograpi.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'GET',
                        'path' => '/api/v1/admin/claude-media',
                        'summary' => 'Status & endpoint konektor Claude/ChatGPT MCP media intake.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/api/v1/admin/claude-media/regenerate-key',
                        'summary' => 'Generate ulang key konektor MCP media intake.',
                        'params' => [],
                        'sample_body' => null,
                    ],
                ],
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, array{label: string, description: string, admin_only?: bool}>
     */
    public function availableScopes(bool $includeAdmin = true): array
    {
        return collect(UserApiKey::SCOPES)
            ->filter(fn (array $meta) => $includeAdmin || empty($meta['admin_only']))
            ->all();
    }

    /**
     * Common multi-step workflows so AI agents understand how endpoints chain together.
     *
     * @return array<int, array{title: string, goal: string, steps: array<int, string>}>
     */
    public function workflows(): array
    {
        return [
            [
                'title' => 'Publish / Jadwalkan Post dengan Media',
                'goal' => 'Mengunggah media (atau memakai Galeri) lalu menerbitkan/menjadwalkan post ke satu atau banyak akun.',
                'steps' => [
                    'GET /api/v1/accounts -> ambil daftar ID akun target yang statusnya aktif.',
                    'POST /api/v1/media/upload (multipart field `file`) ATAU POST /api/v1/media/upload-from-gallery (`media_asset_id`) -> dapatkan URL/payload media.',
                    'POST /api/v1/posts -> kirim `mode` ("now", "schedule", atau "recurring"), `content`, `accounts`, serta `media_items` / `scheduled_for`.',
                ],
            ],
            [
                'title' => 'Riset Target & Jalankan Kampanye IG DM Otomatis',
                'goal' => 'Mencari akun target relevan, menyaring dengan AI, lalu menjalankan kampanye DM Instagram.',
                'steps' => [
                    'GET /api/v1/accounts -> pilih koneksi Instagram (Aiograpi) yang aktif dan catat `instagram_connection_id`.',
                    'POST /api/v1/dm-automation/search -> cari username target berdasarkan kata kunci/hashtag.',
                    'POST /api/v1/dm-automation/targets/groups -> simpan target ke dalam grup.',
                    'POST /api/v1/dm-automation/targets/groups/{groupId}/ai-filter -> saring akun target agar relevan secara otomatis.',
                    'POST /api/v1/dm-automation/ai-variants -> buat beberapa variasi pesan DM agar natural.',
                    'POST /api/v1/dm-automation/campaigns -> buat kampanye dengan `target_group_id` dan `instagram_connection_ids`.',
                ],
            ],
            [
                'title' => 'Login Ulang / Sinkronisasi Sesi Instagram (Aiograpi)',
                'goal' => 'Memeriksa dan memulihkan sesi Instagram yang expired atau terkena logout tanpa membuat duplikat sesi.',
                'steps' => [
                    'GET /api/v1/accounts -> cek akun dengan `aiograpi_status` bukan `active` dan ambil `session_name` serta `id`.',
                    'POST /api/v1/instagram/{connectionId}/sync -> coba sinkronkan sesi terlebih dahulu.',
                    'Jika gagal dan butuh login ulang: panggil POST /api/v1/instagram/browser-login/ticket dengan `session_name` yang sama atau POST /api/v1/instagram/connect (`mode=sessionid` / `session_json`, `session_name`).',
                ],
            ],
            [
                'title' => 'Balas Chat WhatsApp Inbox & Kelola AI Agent',
                'goal' => 'Membaca percakapan WhatsApp masuk, membalas chat, dan menguji respons AI Agent.',
                'steps' => [
                    'GET /api/v1/inbox/conversations?status=open -> ambil daftar percakapan yang perlu ditangani.',
                    'GET /api/v1/inbox/conversations/{conversationId} -> baca riwayat pesan lengkap.',
                    'POST /api/v1/inbox/conversations/{conversationId}/reply -> kirim balasan teks ke kontak.',
                    'PATCH /api/v1/inbox/conversations/{conversationId}/status -> tandai `resolved` setelah selesai.',
                ],
            ],
        ];
    }

    /**
     * Standard HTTP status & error JSON format.
     *
     * @return array<int, array{status: int, code: string, meaning: string}>
     */
    public function errorContract(): array
    {
        return [
            ['status' => 401, 'code' => 'api_key_required', 'meaning' => 'Header Authorization: Bearer <key> atau X-API-Key belum dikirim.'],
            ['status' => 401, 'code' => 'invalid_api_key', 'meaning' => 'API Key salah, dinonaktifkan, atau melewati expires_at.'],
            ['status' => 403, 'code' => 'insufficient_scope', 'meaning' => 'API Key tidak memiliki izin scope modul yang diminta.'],
            ['status' => 403, 'code' => 'workspace_forbidden', 'meaning' => 'Pemilik API Key tidak memiliki akses ke X-Workspace-Id tersebut.'],
            ['status' => 403, 'code' => 'admin_required', 'meaning' => 'Endpoint khusus Admin dipanggil oleh API Key milik user non-admin.'],
            ['status' => 422, 'code' => 'validation_error', 'meaning' => 'Payload tidak lolos validasi; cek field `errors` pada body JSON.'],
        ];
    }

    /**
     * Generate a clean, AI-ready Markdown guide (llms.txt / system-prompt friendly).
     *
     * @param  array<int, array<string, mixed>>|null  $workspaces
     */
    public function toLlmsMarkdown(
        string $baseUrl,
        bool $includeAdmin = true,
        ?array $workspaces = null,
        ?string $activeWorkspaceId = null
    ): string {
        $base = rtrim($baseUrl, '/');
        $rootUrl = preg_replace('#/api/v1$#', '', $base) ?: $base;
        $lines = [];

        $lines[] = '# TEBAR Public API v1 — AI Integration Specification';
        $lines[] = '';
        $lines[] = '> Unified REST API for TEBAR social media, WhatsApp GOWA, Instagram Aiograpi, Bulk AI Posts, Media Gallery, Content Ideas, AI Agents, Automations, IG DM Campaigns, Statistics, and Workspaces.';
        $lines[] = '';
        $lines[] = '## Connection & Authentication';
        $lines[] = '- **Base URL**: `'.$base.'`';
        $lines[] = '- **Root Origin**: `'.$rootUrl.'`';
        $lines[] = '- **OpenAPI Schema (JSON)**: `'.$base.'/openapi.json`';
        $lines[] = '- **Live Authenticated Schema**: `GET '.$base.'/schema`';
        $lines[] = '- **Auth Header (required on all endpoints except `/llms.txt` & `/openapi.json`)**:';
        $lines[] = '  - `Authorization: Bearer tbr_live_<YOUR_API_KEY>`';
        $lines[] = '  - OR `X-API-Key: tbr_live_<YOUR_API_KEY>`';
        $lines[] = '- **Workspace Selection (optional per request)**:';
        $lines[] = '  - Header `X-Workspace-Id: <workspace_id>` or query/body `workspace_id`.';
        $lines[] = '  - Falls back to the API Key `default_workspace_id` or user default workspace.';
        $lines[] = '- **Content-Type**: `application/json` (use `multipart/form-data` only for file upload endpoints like `/media/upload`, `/gallery/upload`, `/bulk-posts/parse-excel`, `/contacts/import`).';
        $lines[] = '';

        if ($workspaces !== null && $workspaces !== []) {
            $lines[] = '## Accessible Workspaces Context';
            if ($activeWorkspaceId !== null && $activeWorkspaceId !== '') {
                $lines[] = '- Active Workspace ID: `'.$activeWorkspaceId.'`';
            }
            foreach ($workspaces as $ws) {
                $wsId = (string) ($ws['id'] ?? '');
                $wsName = (string) ($ws['name'] ?? 'Workspace');
                $lines[] = '- `'.$wsId.'` — '.$wsName;
            }
            $lines[] = '';
        }

        $lines[] = '## Response & Error Contract';
        $lines[] = '- Success responses always return JSON with `"ok": true` (except gallery binary preview `/api/v1/gallery/{mediaAssetId}/preview`).';
        $lines[] = '- Error responses return JSON `{"ok": false, "error": "<code>", "message": "<human readable detail>"}`:';
        foreach ($this->errorContract() as $err) {
            $lines[] = '  - `HTTP '.$err['status'].'` (`'.$err['code'].'`): '.$err['meaning'];
        }
        $lines[] = '';

        $lines[] = '## Recommended Multi-Step Workflows for AI Agents';
        foreach ($this->workflows() as $idx => $wf) {
            $lines[] = '### '.($idx + 1).'. '.$wf['title'];
            $lines[] = $wf['goal'];
            foreach ($wf['steps'] as $stepIdx => $step) {
                $lines[] = ($stepIdx + 1).'. '.$step;
            }
            $lines[] = '';
        }

        $lines[] = '## Available Scopes';
        foreach ($this->availableScopes($includeAdmin) as $scopeKey => $meta) {
            $lines[] = '- `'.$scopeKey.'` (**'.$meta['label'].'**): '.$meta['description'];
        }
        $lines[] = '';

        $lines[] = '## Endpoints Reference';
        foreach ($this->groups($includeAdmin) as $grp) {
            $lines[] = '### '.$grp['title'].' (default scope: `'.$grp['scope'].'`)';
            $lines[] = $grp['description'];
            $lines[] = '';

            foreach ($grp['endpoints'] as $ep) {
                $epScope = (string) ($ep['scope'] ?? $grp['scope']);
                $lines[] = '- **`'.$ep['method'].' '.$ep['path'].'` (scope: `'.$epScope.'`)** — '.$ep['summary'];
                if (! empty($ep['params'])) {
                    $paramParts = [];
                    foreach ($ep['params'] as $pName => $pDesc) {
                        $paramParts[] = '`'.$pName.'` ('.$pDesc.')';
                    }
                    $lines[] = '  - Params: '.implode(', ', $paramParts);
                }
                if (! empty($ep['sample_body'])) {
                    $lines[] = '  - Example JSON: `'.json_encode($ep['sample_body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'`';
                }
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * Build a valid OpenAPI 3.0.3 JSON specification for ChatGPT Actions, Postman, Cursor, and SDK generators.
     *
     * @return array<string, mixed>
     */
    public function toOpenApiSpec(string $serverUrl, bool $includeAdmin = true): array
    {
        $origin = rtrim(preg_replace('#/api/v1$#', '', rtrim($serverUrl, '/')) ?: rtrim($serverUrl, '/'), '/');
        $paths = [];
        $tags = [];

        foreach ($this->groups($includeAdmin) as $grp) {
            $tagName = (string) $grp['id'];
            $tags[] = [
                'name' => $tagName,
                'description' => (string) $grp['title'].' — '.$grp['description'],
            ];

            foreach ($grp['endpoints'] as $ep) {
                $fullPath = (string) $ep['path'];
                $method = strtolower((string) $ep['method']);
                $epScope = (string) ($ep['scope'] ?? $grp['scope']);

                $parameters = [];
                if (preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $fullPath, $matches)) {
                    foreach ($matches[1] as $paramName) {
                        $parameters[] = [
                            'name' => $paramName,
                            'in' => 'path',
                            'required' => true,
                            'schema' => ['type' => 'string'],
                        ];
                    }
                }

                $parameters[] = [
                    'name' => 'X-Workspace-Id',
                    'in' => 'header',
                    'required' => false,
                    'description' => 'Optional workspace ID override for this request.',
                    'schema' => ['type' => 'string'],
                ];

                $operation = [
                    'tags' => [$tagName],
                    'summary' => (string) $ep['summary'],
                    'description' => 'Required scope: `'.$epScope.'`.',
                    'parameters' => $parameters,
                    'responses' => [
                        '200' => ['description' => 'Successful JSON response'],
                        '401' => ['description' => 'Missing or invalid API Key'],
                        '403' => ['description' => 'Insufficient scope or forbidden workspace/role'],
                        '422' => ['description' => 'Validation error'],
                    ],
                ];

                if (in_array($method, ['get', 'delete'], true) && ! empty($ep['params'])) {
                    foreach ($ep['params'] as $pName => $pDesc) {
                        $cleanName = trim((string) $pName);
                        if ($cleanName === '' || str_contains($fullPath, '{'.$cleanName.'}')) {
                            continue;
                        }
                        $operation['parameters'][] = [
                            'name' => $cleanName,
                            'in' => 'query',
                            'required' => false,
                            'description' => (string) $pDesc,
                            'schema' => ['type' => 'string'],
                        ];
                    }
                }

                if (in_array($method, ['post', 'put', 'patch'], true)) {
                    $props = [];
                    foreach ((array) ($ep['params'] ?? []) as $pName => $pDesc) {
                        $props[(string) $pName] = [
                            'type' => 'string',
                            'description' => (string) $pDesc,
                        ];
                    }

                    $jsonContent = [
                        'schema' => [
                            'type' => 'object',
                            'properties' => $props !== [] ? $props : new \stdClass(),
                        ],
                    ];
                    if (! empty($ep['sample_body'])) {
                        $jsonContent['example'] = $ep['sample_body'];
                    }

                    $operation['requestBody'] = [
                        'required' => ! empty($ep['sample_body']),
                        'content' => [
                            'application/json' => $jsonContent,
                        ],
                    ];
                }

                if (! isset($paths[$fullPath])) {
                    $paths[$fullPath] = [];
                }
                $paths[$fullPath][$method] = $operation;
            }
        }

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'TEBAR Public API v1',
                'version' => '1.0.0',
                'description' => 'REST API covering all TEBAR features, authenticated via Bearer or X-API-Key.',
            ],
            'servers' => [
                ['url' => $origin, 'description' => 'TEBAR Application Server'],
            ],
            'tags' => $tags,
            'components' => [
                'securitySchemes' => [
                    'BearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                    ],
                    'ApiKeyHeader' => [
                        'type' => 'apiKey',
                        'in' => 'header',
                        'name' => 'X-API-Key',
                    ],
                ],
            ],
            'security' => [
                ['BearerAuth' => []],
                ['ApiKeyHeader' => []],
            ],
            'paths' => $paths,
        ];
    }
}
