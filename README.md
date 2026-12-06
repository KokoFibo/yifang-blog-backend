# Yifang Blog: backend

Backend pengelola konten blog **Yifang Group**, menggantikan panel admin yang dulu menumpang di dalam Astro.
Frontend situs tetap **Astro** (statis) dan membaca artikel dari API backend ini saat build.

| Bagian         | Teknologi                                                                                                                  |
| -------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Backend        | Laravel 12, MySQL 8                                                                                                        |
| Antarmuka      | Vue 3 + Inertia 2 + **PrimeVue 4 (versi gratis, tema Aura)** + Tailwind 4                                                  |
| Editor artikel | TipTap (sama seperti panel lama: warna, tabel, gambar dengan posisi, paste dari Word)                                      |
| Gambar         | Intervention Image → WebP + varian 480/800/1200 + OG 1200×630, disimpan di AWS S3 (atau `public/uploads` saat development) |
| AI             | Google Gemini (terjemahan English → Chinese, saran meta description); Claude sebagai alternatif                            |

**Tanpa komponen bawaan Laravel.** Tidak ada Breeze/Jetstream/Fortify/Livewire/Blade UI. Login, lupa & reset password,
ganti password wajib, profil, toast, dan semua halaman dibuat sendiri dengan PrimeVue. Email reset password memakai template HTML
buatan sendiri (`resources/views/emails`); email tidak bisa memuat PrimeVue karena klien email tidak menjalankan JS/CSS modern.
Yang dipakai dari Laravel hanya mesin inti (routing, session, CSRF, validasi, Eloquent, mailer, rate limiter).

**Tidak ada halaman daftar (register).** Akun hanya bisa ditambah dari menu **Pengguna** oleh yang berizin.

Bahasa panel default adalah **English**. Gunakan satu language switcher di header/login untuk memilih **English** atau
**中文**. Pilihan disimpan di session dan berlaku untuk UI, validation error, toast, email, serta log impor.

---

## 1. Prasyarat

- PHP **8.2+** dengan ekstensi: `pdo_mysql`, `mbstring`, `xml`/`dom`, `fileinfo`, `curl`, `openssl`, `gd` **dengan dukungan WebP** (atau `imagick`), `intl` (disarankan)
- Composer 2, Node.js 20+, MySQL 8 (atau MariaDB 10.6+)
- `php.ini`: `upload_max_filesize = 16M`, `post_max_size = 20M`

## 2. Setup lokal

```bash
composer install
cp .env.example .env
php artisan key:generate

# buat database kosong (utf8mb4), lalu isi DB_* di .env
php artisan migrate --seed

npm install
npm run dev          # terminal 1 (Vite)
php artisan serve    # terminal 2 -> http://localhost:8000
```

`--seed` membuat peran bawaan dan **akun Developer pertama**:

|               |                                                                           |
| ------------- | ------------------------------------------------------------------------- |
| Nama          | Anton                                                                     |
| Email         | `kokonacci@gmail.com`                                                     |
| Password awal | `12345678`                                                                |
| Peran         | **Developer** (semua izin, termasuk mengelola akun Super Admin/Developer) |

Password `12345678` sangat lemah, jadi akun ini dibuat dengan **"wajib ganti password"**: setelah login pertama Anda langsung
diarahkan ke halaman ganti password (minimal 10 karakter, ada huruf dan angka). Untuk server staging/produksi sebaiknya ubah
`SEED_DEV_PASSWORD` di `.env` sebelum `php artisan db:seed`. Seeder aman dijalankan ulang: akun yang sudah ada tidak ditimpa.

Email saat development: `MAIL_MAILER=log` menulis email ke `storage/logs/laravel-*.log`. Salin tautan reset dari sana.
Produksi: isi `MAIL_*` dengan SMTP.

## 3. Peran & izin

Developer dan Super Admin selalu memiliki semua izin (tidak bisa diedit). Peran bawaan lain (Admin, Editor, Penulis) dan peran buatan
sendiri bisa diatur di menu **Peran & Izin**. Akun Developer hanya bisa dilihat/diubah oleh Developer; akun Super Admin hanya oleh
Super Admin atau Developer. Selalu tersisa minimal satu akun Developer/Super Admin yang aktif.

## 4. Impor data dari aplikasi lama

Konten lama (kategori, artikel, media, riwayat slug) disalin dari database MySQL aplikasi Astro lama:

```bash
# isi LEGACY_DB_* di .env, lalu:
php artisan yifang:import-legacy --dry-run   # hanya hitung
php artisan yifang:import-legacy             # database baru harus kosong; --fresh untuk menimpa konten
```

Akun pengguna lama **tidak** disalin (buat ulang dari menu Pengguna). "Dibuat oleh" dipetakan lewat email bila ada yang cocok.
URL gambar di artikel tetap menunjuk lokasi lama; bila memakai bucket S3 yang sama, isi `S3_BUCKET` dan `S3_PUBLIC_BASE_URL` agar sesuai.
Gambar statis lama `/images/blogs/...` tetap di situs publik; panel mengalihkan `/images/*` ke `FRONTEND_URL`, jadi pratinjau tetap tampil.

### 4a. Halaman **Impor Blog** (khusus Developer)

Menu **Administrasi → Impor Blog** (hanya terlihat dan bisa dibuka oleh peran Developer):

1. Siapkan ZIP atau pilih folder berisi artikel `.md`, gambar, atau keduanya. Artikel harus berada di `en/*.md` atau
   `zh/*.md`; gambar boleh berada di folder mana pun.
2. **Unggah & pindai** → pratinjau: jumlah artikel, pasangan terjemahan, yang sudah ada di database, gambar yang ditemukan/hilang.
3. Atur: timpa artikel yang sudah ada (bawaan: dilewati), unggah gambar ke S3 (WebP + varian + OG, URL ditulis ulang), status hasil (terbit/draf).
4. **Mulai impor** → berjalan di latar belakang dengan progress bar dan log. Artikel disimpan dalam satu transaksi (gagal = tidak ada yang tersimpan setengah).

Aturan mode impor:

- **Artikel saja:** artikel disimpan/diperbarui; gambar hanya diproses bila disebut oleh artikel.
- **Gambar saja:** semua gambar valid masuk ke perpustakaan Media sebagai WebP dan varian responsif; tidak ada artikel yang dibuat.
- **Artikel + gambar:** hanya gambar `/images/blogs/...` yang dirujuk artikel terpilih yang diunggah.

Prasyarat: ekstensi PHP `zip` aktif; `upload_max_filesize` dan `post_max_size` di php.ini cukup besar (mis. 64M/80M) untuk ZIP gambar;
bila impor tidak mau berjalan, isi `PHP_CLI_BINARY` di `.env` (mis. `C:/php/php.exe`).
Perintah terminal setara: `php artisan yifang:import-markdown <folder> --images=<folder gambar>` (opsi `--dry-run`, `--overwrite`, `--draft`).

### 4b. Impor dari file Markdown (terminal) (frontend lama berbasis `.md`)

Bila konten lama hanya ada sebagai file Markdown (`src/content/blog/en|zh/*.md`, dikirim sebagai `content-archive/blog` di repo frontend):

```bash
php artisan yifang:import-markdown /path/ke/yifang-web/content-archive/blog --dry-run
php artisan yifang:import-markdown /path/ke/yifang-web/content-archive/blog
```

Tambahkan `--images=` untuk ikut mengunggah gambarnya ke S3 (folder `public/images/blogs` di frontend); URL sampul dan gambar di isi artikel
ditulis ulang ke URL S3 (WebP + varian responsif + OG). Aman diulang: hasil unggahan dicatat di `storage/app/private/import-images-map.json`.

Slug = nama file (URL lama tidak berubah), `en/x.md` dan `zh/x.md` dipasangkan sebagai terjemahan, tag ke-N versi EN dan ZH digabung menjadi satu kategori
dua bahasa, Markdown diubah ke HTML tersaring. Aman dijalankan ulang (artikel dengan bahasa+slug sama diperbarui).

## 5. API untuk Astro (saat build)

Dilindungi token: `FRONTEND_API_TOKEN` di `.env` (buat dengan `php -r "echo bin2hex(random_bytes(32));"`).

```
GET /api/public/posts       -> { count, posts: [...] }         artikel berstatus "published"
GET /api/public/redirects   -> { redirects: [{lang, old_slug, new_slug}] }
Header: Authorization: Bearer <FRONTEND_API_TOKEN>
```

Setiap artikel berisi: `lang, slug, translation_key, title, description, body, format, content_lang, pub_date, updated_date,
author_name, cover_url, cover_alt, cover_srcset, cover_og_url, og_url, tags[], categories[], updated_at`.
`tags` tetap berupa nama kategori dalam bahasa artikel untuk kompatibilitas. `categories[]` berisi `{id, slug, name_en,
name_zh, name}` sehingga frontend dapat memakai satu record kategori dua bahasa untuk label dan filter. `body` adalah HTML
yang sudah disaring.
Integrasi sisi Astro (content loader, redirect, desain blog baru) dikerjakan pada tahap berikutnya.

## 6. Tombol "Terbitkan situs"

Backend menjalankan `FRONTEND_REBUILD_CMD` di server (di latar belakang) dan membaca status dari `FRONTEND_STATUS_FILE`.
Contoh skrip ada di `deploy/frontend-rebuild.sh.example` (build ke folder release baru, ganti symlink secara atomik, antrean bila ada
perubahan saat build berjalan). Kosongkan `FRONTEND_REBUILD_CMD` untuk menonaktifkan tombol (mis. di laptop).
Menyimpan/menerbitkan/membatalkan terbit artikel otomatis memicu build.

## 7. Deploy produksi (ringkas)

1. `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`
2. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://admin...`, `SESSION_SECURE_COOKIE=true`, `MAIL_*`, `S3_*`, `FRONTEND_*`
3. `php artisan migrate --force && php artisan db:seed --force`, lalu `php artisan config:cache route:cache view:cache`
4. nginx + PHP-FPM: contoh di `deploy/nginx.backend.conf.example`. Tidak perlu PM2, queue worker, atau cron.
5. Folder `storage/` dan `bootstrap/cache/` harus bisa ditulis oleh user web server.

Keamanan yang sudah ada: CSRF, sesi database 12 jam, pembatasan percobaan login (5× per email+IP / 15 menit), sesi lain otomatis keluar saat
password berubah, akun nonaktif langsung ditendang, HTML artikel disaring (whitelist tag/atribut/gaya), validasi isi file gambar (bukan
ekstensi), URL gambar dibatasi ke storage sendiri, API publik berbasis token.

## 8. Struktur

```
app/Http/Controllers      Auth/, Ajax/ (JSON untuk widget), Api/ (untuk Astro), halaman Inertia
app/Services              PostService, CategoryService, ImageProcessor, MediaStorage, AiService, BuildService
app/Support               Permissions, HtmlSanitizer, Text (slug), Toast
resources/js/Pages        Auth/, Dashboard, Posts/, Categories/, Media/, Users/, Roles/, Activity/, Profile/
resources/js/Components   RichEditor (TipTap), MediaDialog, dll
resources/js/lib          wysiwyg, word-paste, seo-text, http, format
```

## 9. Catatan

- GIF animasi diubah menjadi WebP **diam** (frame pertama).
- Gambar OG dipotong dari tengah (center crop) ke 1200×630.
- Penghapusan artikel bersifat _soft delete_ (data tetap di database, slug dilepas).
- Kategori yang dibuat saat menerjemahkan dengan AI bisa menjadi baris baru bila nama Chinese belum ada; gabungkan nama EN/ZH di menu Kategori.
<!-- test -->
