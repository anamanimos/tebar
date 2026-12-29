# Dokumentasi API Integrasi Gemini Canvas → Ide TEBAR

Dokumentasi ini menjelaskan cara menghubungkan halaman **Gemini Canvas** (atau tool/script eksternal lainnya) agar gambar dan caption yang dihasilkan dapat langsung disimpan ke papan Kanban **Ide** (`/ideas`) dan Galeri Media (`/gallery`) di TEBAR.

---

## 1. Informasi Dasar & Autentikasi

- **Base URL Produksi**: `https://tebar.damaijaya.my.id`
- **Bebas CSRF & CORS Aktif**: Semua rute `/api/ext/*` mendukung preflight `OPTIONS` dengan `Access-Control-Allow-Origin: *`.
- **Autentikasi Wajib** (pilih salah satu header):
  ```http
  Authorization: Bearer <TEBAR_INTEGRATION_TOKEN>
  ```
  atau
  ```http
  X-Extension-Token: <TEBAR_INTEGRATION_TOKEN>
  ```
- **Cara Membuat Token**:
  1. Buka `/ideas` di TEBAR.
  2. Klik tombol **Integrasi Gemini Canvas** di pojok kanan atas.
  3. Isi nama token (mis. `Gemini Canvas Poster`) lalu klik **+ Buat Token Baru**.
  4. Salin token (hanya ditampilkan satu kali) dan tempelkan ke aplikasi Gemini Canvas Anda.

---

## 2. Daftar Endpoint

### A. Mengambil Daftar Workspace & Kolom Kanban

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

### B. Menyimpan Ide & Gambar dari Gemini Canvas

`POST /api/ext/ideas`

Endpoint ini menerima **JSON** (untuk `images_base64` / `image_url`) maupun **`multipart/form-data`** (untuk upload file/Blob gambar). Gambar yang dikirim otomatis masuk ke Galeri lokal TEBAR (`MediaAsset`) dan langsung tertaut di kartu Ide agar siap dikonversi lewat **Jadikan post** ke `/posts/create`.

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

#### Kode Error Umum
- `401 Unauthorized`: Token tidak valid / sudah dicabut.
- `403 Forbidden`: Token tidak memiliki akses ke `workspace_id` yang dikirim.
- `404 Not Found`: `column_id` tidak ditemukan pada workspace tujuan.
- `422 Unprocessable Entity`: Baik `content`/`caption` maupun gambar tidak ada yang dikirim.

---

## 3. Contoh Kode Siap Pakai di Gemini Canvas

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
      'Accept': 'application/json',
      'Authorization': `Bearer ${token}`,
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

---

## 4. Prompt Siap Tempel ke Chat Gemini Canvas

Anda cukup menyalin instruksi berikut ke chat Gemini Canvas Anda dan menempelkan Token dari modal `/ideas`:

> Tambahkan pengaturan integrasi TEBAR (tersimpan di `localStorage`) berisi `Token API TEBAR` dan pilihan Workspace & Kolom (ambil dari `GET https://tebar.damaijaya.my.id/api/ext/ideas/context` dengan header `Authorization: Bearer <TOKEN>`). Tambahkan juga tombol **"Simpan ke Ide TEBAR"** di bawah hasil gambar dan caption yang mengirim JSON ke `POST https://tebar.damaijaya.my.id/api/ext/ideas` dengan `content` (caption), `workspace_id`, `column_id`, dan `images_base64` (data URL hasil canvas/gambar), lalu tampilkan tautan ke halaman `/ideas`.
