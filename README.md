# Jasa Raharja — Portal Publik & Inventaris Aset

Portal publik **PT Jasa Raharja (Persero) Perwakilan Tasikmalaya** (berita, galeri kegiatan, panduan alur santunan, dan informasi kontak) yang dilengkapi dengan **Dashboard Admin** untuk mengelola berita, galeri foto, inventaris aset tetap (termasuk ekspor Excel, CSV, dan PDF), analitik pengunjung, serta pengaturan konten situs.

---

## Teknologi yang Digunakan

- **Backend**: Laravel 13 (PHP 8.3+)
- **Frontend**: Inertia.js + React 19 + Tailwind CSS v4
- **Database**: MySQL (Produksi/Lokal) & SQLite in-memory (Pengujian otomatis)
- **Ekspor & Media**: Maatwebsite Excel, DomPDF, Intervention Image v4 (kompresi WebP otomatis)

---

## Panduan Instalasi Lengkap (Step-by-Step untuk Pemula)

Ikuti langkah-langkah di bawah ini secara berurutan agar aplikasi berjalan dengan lancar di komputer Anda.

### Tahap 1 — Persiapan Aplikasi (Prasyarat)

Pastikan komputer Anda sudah terpasang aplikasi berikut:

1. **Laragon** *(sangat disarankan untuk Windows)* atau **XAMPP** — sudah menyediakan **PHP 8.3+** dan **MySQL**.
   - Unduh Laragon di: https://laragon.org/download/
   - Pastikan versi PHP yang aktif minimal **PHP 8.3** dan ekstensi `gd`, `mbstring`, `pdo_mysql`, `xml`, `fileinfo` aktif.
2. **Git** — untuk mengunduh kode proyek dari GitHub.
   - Unduh di: https://git-scm.com/downloads
3. **Composer** — untuk mengunduh library PHP / Laravel.
   - Unduh di: https://getcomposer.org/download/ *(jika memakai Laragon Full, Composer biasanya sudah terpasang otomatis)*.
4. **Node.js (versi 20 LTS atau lebih baru)** — untuk membangun tampilan frontend React & Tailwind.
   - Unduh di: https://nodejs.org/

> **Cara mengecek apakah semua sudah terpasang:**
> Buka **Terminal / Command Prompt / PowerShell**, lalu ketik perintah berikut satu per satu:
> ```bash
> php -v
> git --version
> composer -V
> node -v
> npm -v
> ```
> Jika semua memunculkan nomor versi tanpa error, berarti komputer Anda siap lanjut ke Tahap 2.

---

### Tahap 2 — Mengambil Link & Mengunduh Proyek dari GitHub (`git clone`)

#### Langkah 2.1: Salin Link Repository dari GitHub
1. Buka halaman repository proyek di browser:
   **https://github.com/ZidnyAl-HikamMawarist/JasaRaharja**
2. Klik tombol berwarna hijau **`<> Code`** di bagian kanan atas daftar file.
3. Pastikan tab yang dipilih adalah **`HTTPS`**.
4. Klik ikon **Copy (salin)** di sebelah link berikut:
   ```text
   https://github.com/ZidnyAl-HikamMawarist/JasaRaharja.git
   ```

> **Alternatif tanpa Git:** Di menu tombol hijau **`<> Code`** yang sama, Anda juga bisa klik **`Download ZIP`**, lalu ekstrak folder hasil ZIP-nya ke `C:\laragon\www\JasaRaharja` (pastikan tidak ada folder ganda seperti `JasaRaharja\JasaRaharja`).

#### Langkah 2.2: Clone Proyek ke Komputer
1. Buka **Terminal** (di Laragon, klik tombol **Terminal**; atau buka **PowerShell** / **Command Prompt**).
2. Pindah ke folder tempat menyimpan proyek web Anda.
   - Jika menggunakan **Laragon**:
     ```bash
     cd C:\laragon\www
     ```
   - Jika menggunakan **XAMPP**:
     ```bash
     cd C:\xampp\htdocs
     ```
3. Jalankan perintah `git clone` dengan link yang sudah disalin tadi:
   ```bash
   git clone https://github.com/ZidnyAl-HikamMawarist/JasaRaharja.git
   ```
4. Tunggu sampai proses unduh selesai 100%, lalu **masuk ke dalam folder proyek**:
   ```bash
   cd JasaRaharja
   ```

---

### Tahap 3 — Install Library Backend & Frontend

Pastikan posisi terminal Anda sudah berada di dalam folder `JasaRaharja` (misalnya `C:\laragon\www\JasaRaharja>`).

1. **Install library PHP (Laravel & dependensinya):**
   ```bash
   composer install
   ```
   *(Tunggu hingga selesai. Proses ini memerlukan koneksi internet.)*

2. **Install library JavaScript (React, Inertia, Tailwind):**
   ```bash
   npm install
   ```
   *(Tunggu hingga selesai.)*

---

### Tahap 4 — Konfigurasi File `.env` & Buat Database MySQL

#### Langkah 4.1: Salin File Konfigurasi `.env`
Jalankan perintah berikut di terminal untuk membuat file `.env` dari template `.env.example`:

- Di **PowerShell / Command Prompt (Windows)**:
  ```powershell
  copy .env.example .env
  ```
- Di **Git Bash / Laragon Terminal / macOS / Linux**:
  ```bash
  cp .env.example .env
  ```

#### Langkah 4.2: Nyalakan MySQL & Buat Database Kosong
1. Buka **Laragon** lalu klik tombol **Start All** (atau buka **XAMPP Control Panel** lalu klik **Start** pada **Apache** dan **MySQL**).
2. Buka pengelola database:
   - Di Laragon: klik tombol **Database** (HeidiSQL) atau buka `http://localhost/phpmyadmin` di browser.
   - Di XAMPP: buka `http://localhost/phpmyadmin` di browser.
3. Buat **database baru** dengan nama:
   ```text
   jasaraharja
   ```
   *(Pilih collation `utf8mb4_unicode_ci` jika diminta, lalu klik **Create / Buat**).*

#### Langkah 4.3: Cek Pengaturan Database di File `.env`
Buka file `.env` menggunakan Notepad atau VS Code, lalu pastikan bagian `DB_` sesuai dengan pengaturan MySQL di komputer Anda:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=jasaraharja
DB_USERNAME=root
DB_PASSWORD=
```

> **Catatan:** Secara default di Laragon dan XAMPP, `DB_USERNAME` adalah `root` dan `DB_PASSWORD` dikosongkan. Jika MySQL Anda memakai password tertentu, isikan di `DB_PASSWORD=password_anda`.

---

### Tahap 5 — Generate Key, Storage Link, Migrasi & Data Awal

Jalankan perintah berikut **satu per satu** di dalam folder `JasaRaharja`:

1. **Generate kunci keamanan aplikasi (`APP_KEY`):**
   ```bash
   php artisan key:generate
   ```

2. **Hubungkan folder penyimpanan gambar agar bisa tampil di website:**
   ```bash
   php artisan storage:link
   ```

3. **Buat seluruh tabel database sekaligus isi data awal (akun admin, berita contoh, galeri, inventaris, dan pengaturan situs):**
   ```bash
   php artisan migrate --seed
   ```
   *(Jika semua baris menampilkan `DONE`, berarti database berhasil dibuat dan diisi data awal.)*

---

### Tahap 6 — Build Tampilan Frontend & Jalankan Aplikasi

1. **Build file tampilan (CSS & JavaScript) untuk mode siap pakai:**
   ```bash
   npm run build
   ```
   *(Tunggu hingga muncul tulisan `✓ built in ...s`.)*

2. **Jalankan server aplikasi Laravel:**
   ```bash
   php artisan serve
   ```
   Terminal akan menampilkan:
   ```text
   INFO  Server running on [http://127.0.0.1:8000].
   ```

3. **Buka aplikasi di browser (Chrome / Edge / Firefox):**
   - **Halaman Publik**: `http://127.0.0.1:8000`
   - **Halaman Login Admin**: `http://127.0.0.1:8000/login`

> **Tips:** Selama menggunakan aplikasi, **jangan tutup jendela terminal** yang menjalankan `php artisan serve`. Untuk menghentikan server, tekan `Ctrl + C` di terminal.

---

### Mode Development (Opsional — Khusus Developer)

Jika Anda ingin mengedit tampilan React/CSS dengan *hot reload* (perubahan langsung terlihat tanpa `npm run build` ulang), jalankan di **dua terminal terpisah**:

```bash
# Terminal 1
php artisan serve

# Terminal 2
npm run dev
```

Atau jalankan semuanya sekaligus dengan satu perintah:
```bash
composer run dev
```

---

## Akun Admin Default

Setelah menjalankan `php artisan migrate --seed`, Anda dapat masuk ke Dashboard Admin menggunakan akun berikut:

| Field | Nilai |
| --- | --- |
| **URL Login** | `http://127.0.0.1:8000/login` |
| **Username** | `admin` |
| **Email** | `admin@jasaraharja-tasikmalaya.test` |
| **Password** | `JasaRaharja2026!` |

> **Penting:** Segera ganti password bawaan ini melalui menu **Admin → Pengaturan → Akun Admin** sebelum aplikasi digunakan di lingkungan publik. Hanya akun admin pertama yang dibuat di database yang diizinkan mengakses `/admin`.

---

## Pemecahan Masalah Umum (Troubleshooting)

| Masalah yang Muncul | Penyebab & Solusi |
| --- | --- |
| `SQLSTATE[HY000] [2002] Connection refused` | Layanan **MySQL** belum menyala. Buka Laragon/XAMPP lalu nyalakan MySQL terlebih dahulu. |
| `Unknown database 'jasaraharja'` | Database `jasaraharja` belum dibuat. Buat database kosong bernama `jasaraharja` di phpMyAdmin/HeidiSQL (Tahap 4.2). |
| Halaman putih kosong atau error `Vite manifest not found` | Belum menjalankan build frontend. Jalankan `npm run build` di terminal. |
| Gambar upload tidak muncul (broken image) | Symlink storage belum dibuat. Jalankan `php artisan storage:link`. |
| Port `8000` sudah dipakai aplikasi lain | Jalankan server di port lain, misalnya: `php artisan serve --port=8080`, lalu buka `http://127.0.0.1:8080`. |
| Tidak bisa login padahal password benar | Pastikan `php artisan migrate --seed` sudah pernah dijalankan dan tabel `users` sudah terisi. |

---

## Daftar Rute Aplikasi

### Halaman Publik (Tanpa Login)

| Rute | Isi |
| --- | --- |
| `/` | Hero carousel, maklumat layanan, alur santunan 5 langkah, berita terbaru, ringkasan aset, galeri |
| `/berita` | Arsip berita dengan pencarian dan filter kategori |
| `/berita/{slug}` | Detail berita lengkap dengan berita terkait |
| `/galeri` | Galeri foto masonry dengan filter kategori dan lightbox |
| `/kontak` | Alamat, jam kerja, wilayah layanan, peta Google Maps, profil, FAQ |
| `/login` | Halaman masuk admin |

### Panel Admin (Perlu Login)

| Rute | Isi |
| --- | --- |
| `/admin` | Dashboard ringkasan statistik aset, berita, galeri, dan grafik publikasi 12 bulan |
| `/admin/berita` | CRUD berita, toggle tayang/draft, tandai sorotan |
| `/admin/kategori-berita` | Kategori berita beserta warna label |
| `/admin/galeri` | CRUD foto galeri kegiatan |
| `/admin/kategori-galeri` | Kategori galeri |
| `/admin/inventaris` | CRUD aset tetap, filter kondisi/kategori/lokasi, ekspor Excel/CSV/PDF |
| `/admin/kategori-aset` | Kategori aset beserta kode prefix untuk penomoran otomatis |
| `/admin/pengunjung` | Log analitik pengunjung halaman publik |
| `/admin/pengaturan` | Seluruh teks dan kontak landing page, kop surat PDF, serta profil & password admin |

Ekspor inventaris tersedia di `/admin/inventaris/ekspor/{excel|csv|pdf}` dan otomatis mengikuti filter yang sedang aktif.

---

## Struktur Data

- `site_settings` — key/value untuk seluruh konten landing page & kop surat PDF
- `article_categories`, `articles` — berita beserta kategori, status tayang, dan sorotan
- `gallery_categories`, `gallery_photos` — galeri foto kegiatan
- `asset_categories`, `asset_conditions`, `assets` — inventaris aset tetap
- `visitor_logs` — log pengunjung halaman publik
- `users` — akun admin (dilengkapi kolom `username`, `phone`, `role_label`)

---

## Catatan Operasional

- Semua teks landing page, nomor kontak, FAQ, alur santunan, dan kop surat diatur langsung dari menu **Pengaturan**, tanpa perlu mengedit kode.
- Nomor WhatsApp diisi format internasional tanpa tanda `+` (contoh: `6281200000000`).
- Embed Google Maps diisi dengan nilai URL `src` dari iframe Google Maps.
- Gambar yang diunggah otomatis dikompresi ke format **WebP** dan dibuat thumbnail.
- Sesi admin berakhir otomatis setelah **120 menit** tanpa aktivitas.
- Kode aset dibuat otomatis dengan pola `JR-TSK-{KODE}-{TAHUN}-{URUT}` apabila kolom kode dikosongkan.

---

## Pengujian Otomatis (Testing)

Untuk memverifikasi seluruh fitur dan keamanan sistem secara otomatis (berjalan di SQLite in-memory sehingga tidak mengubah data MySQL):

```bash
composer run test
```
atau
```bash
php artisan config:clear
php artisan test
```
