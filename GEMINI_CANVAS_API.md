# Dokumentasi Integrasi Gemini Canvas — TEBAR

TEBAR menyediakan **2 mode integrasi Gemini Canvas** agar gambar (dan caption) yang dihasilkan di aplikasi **Gemini Canvas** / **Google Canvas** dapat langsung masuk ke TEBAR secara otomatis tanpa perlu download/upload manual satu per satu.

| Mode | Tujuan | Autentikasi | Endpoint Utama |
|---|---|---|---|
| **1. Bulk Post (`bulk-canvas`)** | Mengisi gambar item antrean **Bulk Post** (`/posts/bulk`) yang belum punya gambar secara bertahap + auto-save ke Galeri | Query `?token=cbd_...`, `Authorization: Bearer cbd_...`, `X-Extension-Token`, `X-Canvas-Token`, atau body `token` | `GET /api/ext/bulk-canvas/{draft_id}?token=...` & `POST .../posts/{item_uid}` |
| **2. Ide TEBAR (`ideas`)** | Menyimpan gambar + caption baru ke papan Kanban **Ide** (`/ideas`) & Galeri | `Authorization: Bearer <TOKEN>` atau `X-Extension-Token` | `GET /api/ext/ideas/context` & `POST /api/ext/ideas` |

- **Base URL Produksi**: `https://tebar.damaijaya.my.id`
- **Bebas CSRF & CORS Aktif**: Seluruh endpoint `/api/ext/*` melewati middleware `ExternalApiCors`, mendukung preflight `OPTIONS` dan mengizinkan origin aplikasi Gemini Canvas (`Access-Control-Allow-Origin: *`).
- **Batasan Media**: Maksimal **25 MB** per gambar, mendukung format `image/png`, `image/jpeg`, `image/webp`, dan (khusus `bulk-canvas`) `image/gif`.

---

## Bagian I — Integrasi Bulk Post (`/posts/bulk` ↔ Gemini Canvas)

Mode ini digunakan saat Anda membuat banyak konten di halaman **Bulk Post** (`/posts/bulk`, Langkah 5: *Preview & Eksekusi*) dan ingin **Gemini Canvas** men-generate gambar hanya untuk item yang masih kosong (`needs_image: true`) lalu mengirim hasilnya satu per satu (atau per batch) ke TEBAR.

### 1. Alur Kerja dari UI TEBAR

1. Buka `/posts/bulk` dan selesaikan Langkah 1–4 hingga masuk ke **Langkah 5 (Preview & Eksekusi)**.
2. Klik tombol **Tambahkan Gambar lewat Google Canvas** (tersedia di header card Langkah 5).
3. TEBAR otomatis menyimpan draf Bulk ke database dan memanggil `POST /api/bulk-posts/canvas-link` untuk menghasilkan **Link Draft Post** yang sudah menyertakan **Token** beserta token upload terpisah:
   ```text
   https://tebar.damaijaya.my.id/api/ext/bulk-canvas/{draft_id}?token=cbd_{draft_id}_{nonce}
   ```
   *(Anda dapat menekan **Buat Token & Link Baru** kapan saja untuk memutar ulang `nonce` dan menonaktifkan token/link sebelumnya).*
4. Salin Link Draft Post (atau salin **Token Upload** + **Prompt Integrasi** dari modal) dan tempelkan ke aplikasi Gemini Canvas Anda. Token tersebut bisa dikirim lewat query `?token=`, header `Authorization: Bearer <token>`, `X-Canvas-Token`, `X-Extension-Token`, maupun field JSON `"token"` saat mengunggah ke masing-masing post.
5. Saat Gemini Canvas memanggil `POST` pada link tersebut, gambar otomatis:
   - Dinamai sesuai **Format Nama File** dari Tab 2 (`item.filename` atau pola `filename_prompt`) meskipun aplikasi pengirim mengirim nama generik
   - Disimpan ke storage lokal `bulk_assets/{asset_id}/...`
   - Didaftarkan ke **Galeri Media** (`media_assets` dengan `source_type = "gemini_canvas"`)
   - Ditautkan ke item yang cocok pada draf Bulk Post, mengubah status item menjadi **`Siap` (`ready`)**, dan menghapus pesan error sebelumnya.
   - Modal & live strip di `/posts/bulk` memeriksa pembaruan otomatis tiap **3 detik** dan menampilkan progress bar + daftar file yang baru masuk.

> **Endpoint Internal UI (Membutuhkan Sesi Login TEBAR)**:
> `POST /api/bulk-posts/canvas-link` dengan body JSON `{ "draft_id": 4, "regenerate": false }` mengembalikan `{ "ok": true, "draft_id": 4, "token": "cbd_4_...", "canvas_url": "...", "reference_url": "...", "total_items": 100, "missing_count": 80, "ready_count": 20, "published_count": 0 }`.

---

### 2. Membaca Daftar Post yang Belum Bergambar

`GET /api/ext/bulk-canvas/{draft_id}?token={token}`

*(Kompatibel juga dengan `GET /api/ext/bulk-canvas/{token}` atau token via header `Authorization: Bearer {token}` / `X-Extension-Token` / `X-Canvas-Token`).*

- **Headers Disarankan**:
  ```http
  Accept: application/json
  ```
- **Response `200 OK`**:
  ```json
  {
    "ok": true,
    "draft_id": 4,
    "draft_title": "Promo Seragam Sekolah",
    "workspace_id": "79541bc4-c7ab-4710-b9e6-640527372241",
    "token": "cbd_4_abc123...",
    "endpoint_url": "https://tebar.damaijaya.my.id/api/ext/bulk-canvas/4?token=cbd_4_abc123...",
    "upload_url": "https://tebar.damaijaya.my.id/api/ext/bulk-canvas/4?token=cbd_4_abc123...",
    "upload_by_token_url": "https://tebar.damaijaya.my.id/api/ext/bulk-canvas/upload?token=cbd_4_abc123...",
    "reference_image_url": "https://tebar.damaijaya.my.id/api/ext/bulk-canvas/4/reference?token=cbd_4_abc123...",
    "image_prompt": "Foto katalog seragam sekolah rapi pencahayaan studio",
    "fixed_rules": "Pertahankan logo di dada kiri",
    "total_items": 100,
    "missing_count": 80,
    "ready_count": 20,
    "published_count": 0,
    "items": [
      {
        "uid": "item-1",
        "index": 1,
        "keyword": "Konveksi Seragam SMA Malang",
        "variables": { "keyword": "Konveksi Seragam SMA Malang" },
        "platform": "instagram",
        "platform_label": "Instagram",
        "account_name": "Seragam Malang",
        "title": "Promo Seragam SMA Berkualitas",
        "caption": "Pesan seragam SMA bahan tebal dan adem...",
        "hashtags": "#seragamsma #konveksimalang",
        "filename": "konveksi-seragam-sma-malang.png",
        "scheduled_at": "2026-12-31T18:00",
        "status": "pending",
        "has_image": false,
        "needs_image": true,
        "preview_url": "",
        "token": "cbd_4_abc123...",
        "upload_url": "https://tebar.damaijaya.my.id/api/ext/bulk-canvas/4/posts/item-1?token=cbd_4_abc123...",
        "suggested_prompt": "Foto katalog seragam sekolah rapi pencahayaan studio Elemen wajib dipertahankan: Pertahankan logo di dada kiri"
      }
    ],
    "all_items": [],
    "gallery_url": "https://tebar.damaijaya.my.id/gallery"
  }
  ```
- **Catatan Field**:
  - `token`: Token autentikasi yang dapat digunakan untuk membaca draf sekaligus upload ke masing-masing post.
  - `items`: hanya berisi item dengan `needs_image: true` (`status !== "published"` dan belum punya gambar); tiap item memiliki `item.token` dan `item.upload_url` khusus post tersebut.
  - `all_items`: seluruh item dalam draf.
  - `reference_image_url`: URL gambar referensi dari Langkah 3 (jika Anda mengunggah gambar referensi), atau `null` jika tidak ada.

### 3. Mengambil Gambar Referensi (Opsional)

`GET /api/ext/bulk-canvas/{draft_id}/reference?token={token}`

Mengembalikan biner gambar referensi (`image/png`, `image/jpeg`, atau `image/webp`) dengan header CORS aktif sehingga bisa langsung dimuat ke `<img crossOrigin="anonymous">` atau dikonversi ke Base64 di Gemini Canvas sebagai acuan *image-to-image*. Mengembalikan `404` jika token tidak valid atau draf tidak memiliki gambar referensi.

---

### 4. Mengirim Hasil Generate Gambar ke Masing-Masing Post di TEBAR

Anda dapat memilih salah satu cara berikut menggunakan **token yang sama**:
1. **Per Post Langsung**: `POST /api/ext/bulk-canvas/{draft_id}/posts/{item_uid}?token={token}` (`item.upload_url`)
2. **Endpoint Token Saja**: `POST /api/ext/bulk-canvas/upload` dengan header `Authorization: Bearer {token}` atau body `"token": "{token}"`
3. **Endpoint Draft Link**: `POST /api/ext/bulk-canvas/{draft_id}?token={token}` (atau `POST /api/ext/bulk-canvas/{token}`)

Mendukung **JSON** maupun **`multipart/form-data`**. Server otomatis mengunci row draf (`lockForUpdate`), menyimpan file, membuat record Galeri (`MediaAsset`), dan mengikat gambar ke item yang dituju.

#### Format A — JSON 1 Gambar per Item (Paling Direkomendasikan untuk Upload Bertahap)
```http
POST https://tebar.damaijaya.my.id/api/ext/bulk-canvas/4/posts/item-1?token=cbd_4_abc123...
Authorization: Bearer cbd_4_abc123...
Content-Type: application/json
Accept: application/json
```
```json
{
  "token": "cbd_4_abc123...",
  "item_uid": "item-1",
  "index": 1,
  "filename": "konveksi-seragam-sma-malang.png",
  "image_base64": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUg..."
}
```

#### Format B — JSON Batch (`items` atau `images_base64`, Maks 25 Gambar/Request)
```json
{
  "items": [
    {
      "item_uid": "item-1",
      "index": 1,
      "filename": "seragam-sma-1.png",
      "image_base64": "data:image/png;base64,iVBORw0KGgo..."
    },
    {
      "item_uid": "item-2",
      "index": 2,
      "filename": "seragam-sma-2.png",
      "image_url": "https://cdn.example.com/generated-2.png"
    }
  ]
}
```

#### Format C — `multipart/form-data` (Upload File/Blob)
Field yang didukung: `images[]`, `files[]`, `image`, atau `file`, disertai `item_uid` / `uid`, `index`, dan `filename` / `name` (opsional).

#### Format D — URL Gambar Publik (`image_url`)
Server dapat mengunduh gambar dari URL publik `http://` / `https://` yang valid (localhost dan IP privat diblokir demi proteksi SSRF).

#### Pencocokan Item & Penamaan File Otomatis
1. **Pencocokan Item (`findMatchingItemIndex`)**:
   - Mencocokkan `item_uid` (atau `uid`) dengan `uid` item di draf.
   - Jika tidak ketemu, mencocokkan `index` numerik (`>= 1`).
   - Jika `item_uid` dan `index` tidak dikirim, otomatis diisi ke **item pertama yang belum `published` dan belum memiliki gambar**.
2. **Penegakan Format Nama File Tab 2 (`resolveFormattedFilename`)**:
   - Nama file yang sudah terbentuk dari Tab 2 **Format Nama File** (`item.filename`) maupun pola `default_template.filename` / `filename_prompt` pada draf diprioritaskan di atas nama file bawaan dari Gemini Canvas agar nama file di Galeri & parameter `?name=` saat publish tetap konsisten.

#### Response `201 Created`
```json
{
  "ok": true,
  "draft_id": 4,
  "saved_count": 1,
  "items": [
    {
      "item_uid": "item-1",
      "index": 1,
      "media_asset_id": 2150,
      "asset_id": "6c5cd9fb-85b5-4eb0-b630-eed222082f1e",
      "stored_file": "canvas_001_a1b2c3.png",
      "filename": "konveksi-seragam-sma-malang.png",
      "preview_url": "https://tebar.damaijaya.my.id/api/bulk-posts/preview/6c5cd9fb-85b5-4eb0-b630-eed222082f1e/canvas_001_a1b2c3.png",
      "gallery_preview_url": "https://tebar.damaijaya.my.id/api/gallery/2150/preview"
    }
  ],
  "item": { "item_uid": "item-1", "index": 1, "media_asset_id": 2150 },
  "media_asset_id": 2150,
  "preview_url": "https://tebar.damaijaya.my.id/api/bulk-posts/preview/6c5cd9fb-85b5-4eb0-b630-eed222082f1e/canvas_001_a1b2c3.png",
  "total_items": 100,
  "missing_count": 79,
  "ready_count": 21,
  "published_count": 0,
  "message": "1 gambar dari Google Canvas tersimpan ke Galeri & draft Bulk Post."
}
```

#### Error Response Umum (`bulk-canvas`)
- `404 Not Found`: Format token tidak cocok (`/^cbd_(\d+)_([A-Za-z0-9]{16,64})$/`), draf tidak ditemukan, atau `nonce` sudah di-regenerate.
- `422 Unprocessable Entity`: Tidak ada gambar valid (`image_base64`, `images_base64`, file, atau `image_url`), gambar melebihi `25 MB`, atau format bukan gambar valid.

---

### 5. Contoh Kode JS Siap Pakai (Bulk Post)

```js
async function loadMissingBulkItems(canvasUrl) {
  const res = await fetch(canvasUrl, {
    method: 'GET',
    headers: { Accept: 'application/json' },
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.message || `HTTP ${res.status}`);
  }
  return data; // data.items berisi array item dengan needs_image === true
}

async function uploadBulkCanvasImage(canvasUrl, item, imageBase64) {
  const res = await fetch(canvasUrl, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({
      item_uid: item.uid,
      index: item.index,
      filename: item.filename,
      image_base64: imageBase64,
    }),
  });
  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.message || `HTTP ${res.status}`);
  }
  return data;
}
```

### 6. Prompt Siap Tempel ke Gemini Canvas (Bulk Post)

Salin prompt berikut (atau gunakan tombol **Salin Prompt** langsung di modal TEBAR yang sudah terisi link draf Anda):

> Tambahkan fitur integrasi TEBAR Bulk Post lewat Link Draft ini di aplikasi Google Canvas:
> 1. Sediakan input Link Draft TEBAR (cth: `https://tebar.damaijaya.my.id/api/ext/bulk-canvas/cbd_...`) dan tombol **"Muat Post Belum Bergambar"**.
> 2. Saat tombol diklik, panggil `fetch(linkUrl, { headers: { Accept: 'application/json' } })` (method `GET`) untuk mengambil daftar post pada `response.items` (hanya post yang belum memiliki gambar) serta `response.reference_image_url` (opsional jika tersedia).
> 3. Tampilkan daftar `response.items` beserta `keyword`, `title`/`caption`, dan `response.missing_count`. Generate gambar secara bertahap satu per satu untuk setiap item di `response.items` memakai `item.suggested_prompt` (dan `reference_image_url` jika ada).
> 4. Begitu 1 gambar selesai digenerate, langsung kirim ke endpoint yang sama:
>    `POST <linkUrl>` (`Content-Type: application/json`)
>    Body JSON: `{ "item_uid": item.uid, "index": item.index, "filename": item.filename, "image_base64": dataUrl }`
>    Server TEBAR otomatis menyimpan gambar ke Galeri & mengubah status item di draft menjadi Siap.

---

## Bagian II — Integrasi Ide TEBAR (`/ideas` ↔ Gemini Canvas)

Mode ini digunakan agar gambar dan caption yang dibuat di Gemini Canvas dapat dikirim langsung ke papan Kanban **Ide** (`/ideas`) dan Galeri Media (`/gallery`) di TEBAR.

### 1. Cara Membuat Token API
1. Buka `/ideas` di TEBAR.
2. Klik tombol **Integrasi Gemini Canvas** di pojok kanan atas.
3. Isi nama token (mis. `Gemini Canvas Poster`) lalu klik **+ Buat Token Baru**.
4. Salin token (hanya ditampilkan satu kali) dan gunakan pada salah satu header berikut:
   ```http
   Authorization: Bearer <TEBAR_INTEGRATION_TOKEN>
   ```
   atau
   ```http
   X-Extension-Token: <TEBAR_INTEGRATION_TOKEN>
   ```

---

### 2. Mengambil Daftar Workspace & Kolom Kanban

`GET /api/ext/ideas/context`

Opsional query parameter: `?workspace_id=<id>` (jika ingin mengambil kolom pada workspace tertentu).

- **Response `200 OK`**:
  ```json
  {
    "ok": true,
    "user": {
      "id": 1,
      "name": "Choirul Anam",
      "email": "user@damaijaya.my.id",
      "role": "user"
    },
    "token_name": "Gemini Canvas Poster",
    "workspaces": [
      {
        "id": "ws-1",
        "name": "Seragam Malang",
        "is_default": true,
        "columns": [
          { "id": 1, "workspace_id": "ws-1", "name": "Ide", "sort_order": 1, "is_ready_column": false },
          { "id": 2, "workspace_id": "ws-1", "name": "Dikerjakan", "sort_order": 2, "is_ready_column": false },
          { "id": 3, "workspace_id": "ws-1", "name": "Siap", "sort_order": 3, "is_ready_column": true }
        ]
      }
    ],
    "active_workspace_id": "ws-1",
    "columns": [
      { "id": 1, "workspace_id": "ws-1", "name": "Ide", "sort_order": 1, "is_ready_column": false },
      { "id": 2, "workspace_id": "ws-1", "name": "Dikerjakan", "sort_order": 2, "is_ready_column": false },
      { "id": 3, "workspace_id": "ws-1", "name": "Siap", "sort_order": 3, "is_ready_column": true }
    ],
    "ideas_url": "https://tebar.damaijaya.my.id/ideas"
  }
  ```

---

### 3. Menyimpan Ide & Gambar dari Gemini Canvas

`POST /api/ext/ideas`

Menerima **JSON** (`images_base64` / `image_url`) maupun **`multipart/form-data`** (upload file/Blob gambar). Gambar yang dikirim otomatis masuk ke Galeri lokal TEBAR (`MediaAsset`) dan langsung tertaut di kartu Ide agar siap dikonversi lewat **Jadikan post** ke `/posts/create`.

#### Opsi Format 1 — JSON (`images_base64`, Paling Praktis untuk HTML Canvas / React)
```http
POST https://tebar.damaijaya.my.id/api/ext/ideas
Authorization: Bearer <TEBAR_INTEGRATION_TOKEN>
Content-Type: application/json
Accept: application/json
```
```json
{
  "content": "Caption promo seragam sekolah edisi tahun ajaran baru!",
  "workspace_id": "ws-1",
  "column_name": "Siap",
  "images_base64": [
    "data:image/png;base64,iVBORw0KGgoAAAANSUhEUg..."
  ]
}
```

#### Parameter yang Didukung
| Field | Tipe | Keterangan |
|---|---|---|
| `content` atau `caption` | `string` (maks 5000) | Isi ide / draf caption. Boleh kosong jika melampirkan minimal 1 gambar (otomatis diisi `"Ide visual dari Gemini Canvas"`). |
| `workspace_id` | `string` (opsional) | ID workspace tujuan. Jika kosong, otomatis memakai workspace default/pertama milik user. |
| `column_id` | `integer` (opsional) | ID kolom Kanban tujuan. |
| `column_name` | `string` (opsional) | Nama kolom (*case-insensitive*), mis. `"Ide"`, `"Dikerjakan"`, atau `"Siap"`. Jika `column_id` & `column_name` kosong, masuk ke kolom pertama (`Ide`). |
| `images_base64` / `image_base64` | `array` / `string` | Data URI `data:image/png;base64,...` atau objek `{ "data": "...", "filename": "poster.png" }`. Maksimal 10 gambar, ukuran maks 25 MB/gambar. |
| `images[]` / `image` / `file` | `File` / `Blob` | File upload via `multipart/form-data` (maks 10 file). |
| `image_urls` / `image_url` | `array` / `string` | URL publik `https://...` gambar untuk diunduh dan disimpan ke galeri lokal TEBAR. |

#### Opsi Format 2 — `multipart/form-data` (Upload File/Blob)
```js
const fd = new FormData();
fd.append('content', captionText);
if (workspaceId) fd.append('workspace_id', workspaceId);
fd.append('column_name', 'Ide');
fd.append('images[]', imageBlob, 'gemini-canvas.png');

const res = await fetch('https://tebar.damaijaya.my.id/api/ext/ideas', {
  method: 'POST',
  headers: {
    'Authorization': `Bearer ${TEBAR_TOKEN}`,
    'Accept': 'application/json',
  },
  body: fd,
});
```

#### Response `201 Created`
```json
{
  "ok": true,
  "idea": {
    "id": 42,
    "workspace_id": "ws-1",
    "column_id": 3,
    "column_name": "Siap",
    "content": "Caption promo seragam sekolah edisi tahun ajaran baru!",
    "media_asset_ids": [188],
    "media": [
      {
        "media_asset_id": 188,
        "name": "gemini-canvas-1.png",
        "mime_type": "image/png",
        "preview_url": "https://tebar.damaijaya.my.id/api/gallery/188/preview"
      }
    ],
    "ideas_url": "https://tebar.damaijaya.my.id/ideas",
    "create_post_url": "https://tebar.damaijaya.my.id/posts/create?idea=42"
  },
  "message": "Ide tersimpan ke kolom \"Siap\" (1 media)."
}
```

#### Kode Error Umum (`ideas`)
- `401 Unauthorized`: Token tidak valid / sudah dicabut.
- `403 Forbidden`: Token tidak memiliki akses ke `workspace_id` yang dikirim.
- `404 Not Found`: `column_id` tidak ditemukan pada workspace tujuan.
- `422 Unprocessable Entity`: Baik `content`/`caption` maupun gambar tidak ada yang dikirim.

---

### 4. Contoh Kode JS Siap Pakai (Ide TEBAR)

```js
async function saveToTebarIdeas({
  baseUrl = 'https://tebar.damaijaya.my.id',
  token,
  caption,
  imagesBase64 = [],
  workspaceId = '',
  columnName = 'Ide',
}) {
  const res = await fetch(`${baseUrl.replace(/\/$/, '')}/api/ext/ideas`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify({
      content: caption,
      workspace_id: workspaceId || undefined,
      column_name: columnName,
      images_base64: imagesBase64,
    }),
  });

  const data = await res.json();
  if (!res.ok || !data.ok) {
    throw new Error(data.message || `HTTP ${res.status}`);
  }
  return data;
}
```

### 5. Prompt Siap Tempel ke Gemini Canvas (Ide TEBAR)

> Tambahkan pengaturan integrasi TEBAR (tersimpan di `localStorage`) berisi `Token API TEBAR` dan pilihan Workspace & Kolom (ambil dari `GET https://tebar.damaijaya.my.id/api/ext/ideas/context` dengan header `Authorization: Bearer <TOKEN>`). Tambahkan juga tombol **"Simpan ke Ide TEBAR"** di bawah hasil gambar dan caption yang mengirim JSON ke `POST https://tebar.damaijaya.my.id/api/ext/ideas` dengan `content` (caption), `workspace_id`, `column_id`, dan `images_base64` (data URL hasil canvas/gambar), lalu tampilkan tautan ke halaman `/ideas`.

---

## Bagian III — Troubleshooting Singkat

- **CORS Error di Preview Gemini Canvas**: Pastikan URL diawali `/api/ext/...` (bukan `/api/bulk-posts/...`), serta tidak mengirim cookie/credential browser (`credentials: 'omit'` / default `fetch`).
- **`Link draft Google Canvas tidak valid` (`404`) di Bulk Post**: Draf sudah dihapus atau Anda menekan tombol **Buat Link Baru** (yang mengganti `canvas_nonce`). Klik ulang **Tambahkan Gambar lewat Google Canvas** di Langkah 5 untuk mengambil link aktif terbaru.
- **Gambar Referensi tidak termuat ke Canvas**: Gunakan URL dari `reference_image_url` (`/api/ext/bulk-canvas/{token}/reference`) dengan `<img crossOrigin="anonymous" />` agar `<canvas>` tidak terkena *tainted canvas*.
- **Item `published` tidak tertimpa**: Secara desain, item yang sudah terjadwal/terbit (`status === "published"`) dilewati dari daftar `items` agar tidak mengubah media postingan yang sudah terkirim.
