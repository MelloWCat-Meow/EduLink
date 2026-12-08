# Menjalankan EduLink Tutor untuk QA

Panduan ini untuk branch pengujian QA saja. Aplikasi berjalan di komputer Anda dan dibagikan ke penguji lewat ngrok. Ini **bukan** production, dan branch ini tidak di-merge ke `main` atau `dev`.

> **Peringatan keamanan.** Dengan Mode QA, siapa pun yang memegang alamat ngrok bisa masuk sebagai akun mana pun (termasuk admin) lewat panel `/qa`, tanpa kata sandi, dan bisa menghapus seluruh data QA. Bagikan alamat hanya kepada penguji, jangan unggah alamatnya ke grup publik, dan **matikan ngrok setelah sesi uji selesai**. Jangan pernah mengisi data pribadi sungguhan.

## Apa itu Mode QA

Mode QA menyala hanya kalau `EDULINK_QA=true` **dan** `APP_ENV` bukan `production`. Penjaganya satu: `App\Support\ModeQa::aktif()`, dipakai middleware `PastikanModeQa` dan semua tampilan QA. Saat mati, route `/qa/...` menjawab 404, pita dan tombol QA tidak muncul, dan aplikasi berperilaku persis seperti `main`.

Saat menyala:

- pita "Lingkungan uji QA, bukan production" di atas setiap halaman, dengan tautan ke panel;
- panel `/qa`: ganti akun tanpa kata sandi, daftar kata sandi akun contoh, tautan aktivasi dan atur ulang kata sandi terbaru, tombol tugas terjadwal, tambah data QA, atur ulang data;
- mesin waktu di detail pesanan (orang tua, tutor, admin) dan di panel;
- "Simulasikan pembayaran terlambat" di halaman konfirmasi pembayaran;
- tanggal mulai pesanan boleh hari ini.

## Yang dibutuhkan

PHP 8.4+, Composer, Node.js dan npm, MySQL atau MariaDB, serta [ngrok](https://ngrok.com/) (akun gratis cukup; jalankan `ngrok config add-authtoken ...` sekali).

## Langkah dari nol

1. **Ambil kode branch QA** dan pasang dependensi:

   ```bash
   composer install
   npm install
   ```

2. **Buat database khusus QA.** Jangan memakai database pengembangan (`edulink`) atau production, karena "Atur ulang data" menghapus seluruh isinya.

   ```bash
   mariadb -u root -e "CREATE DATABASE edulink_qa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```

3. **Buat `.env.qa`** dari template, lalu periksa isinya:

   ```bash
   cp .env.qa.example .env.qa
   ```

   | Variabel | Isi | Keterangan |
   |---|---|---|
   | `APP_ENV` | `qa` | Bukan `production`. Laravel membaca `.env.qa` karena perintah dijalankan dengan `APP_ENV=qa`. |
   | `APP_KEY` | kosong | Diisi otomatis oleh skrip (`key:generate`). |
   | `APP_DEBUG` | `false` | Penguji melihat halaman galat biasa, bukan stack trace. |
   | `APP_URL` | alamat ngrok, mis. `https://abcd-1234.ngrok-free.app` | Harus sama persis dengan alamat yang dibuka penguji. |
   | `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `edulink_qa` dan kredensial Anda | Skrip menolak jalan kalau sama dengan database di `.env`. |
   | `EDULINK_QA` | `true` | Menyalakan Mode QA. |
   | `TRUSTED_PROXIES` | `127.0.0.1,::1` | Agen ngrok berjalan di komputer yang sama. Jangan isi `*`. |
   | `MAIL_MAILER` | `log` | Tidak ada email sungguhan; tautan terbaru tampil di `/qa`. |

   `.env.qa` sudah masuk `.gitignore`.

4. **Jalankan ngrok** di terminal pertama dan catat alamat `https://...` yang diberikan:

   ```bash
   ngrok http 8000
   ```

5. **Jalankan skrip penyiapan** di terminal kedua, dengan alamat ngrok tadi:

   ```bash
   bin/qa-mulai.sh https://abcd-1234.ngrok-free.app
   ```

   Skrip ini:
   - menolak jalan kalau `EDULINK_QA` bukan `true`, `APP_ENV=production`, atau database QA sama dengan database pengembangan;
   - mengisi `APP_URL`, membuat `APP_KEY` bila kosong;
   - menghapus `public/hot` dan menjalankan `npm run build` (aset dari build, bukan dev server Vite);
   - menjalankan `php artisan edulink:atur-ulang-data --force`, yaitu `migrate:fresh --seed --drop-views` plus data QA;
   - menampilkan akun contoh, lalu menjalankan `php artisan serve` di port 8000.

   Tambahkan `--tanpa-serve` kalau hanya ingin menyiapkan data.

6. **Bagikan** `https://abcd-1234.ngrok-free.app/qa` ke penguji, bersama [alur-uji.md](alur-uji.md). ngrok gratis menampilkan halaman peringatan sekali; penguji cukup menekan **Visit Site**.

## Kalau alamat ngrok berubah

Alamat ngrok gratis berubah setiap kali ngrok dijalankan ulang. Data tidak perlu dihapus:

1. Ubah `APP_URL` di `.env.qa` ke alamat baru.
2. Jalankan `APP_ENV=qa php artisan optimize:clear`.
3. Hentikan `php artisan serve` (Ctrl+C) dan jalankan lagi: `APP_ENV=qa php artisan serve --port=8000`.
4. Tautan aktivasi yang dibuat sebelum alamat berubah tidak berlaku lagi (tanda tangannya untuk alamat lama). Minta tautan baru.

## Perintah manual

Semua perintah artisan untuk QA diberi `APP_ENV=qa` di depannya supaya memakai `.env.qa`:

```bash
APP_ENV=qa php artisan edulink:atur-ulang-data --force   # data contoh + data QA dari nol
APP_ENV=qa php artisan serve --port=8000
APP_ENV=qa php artisan optimize:clear
```

`migrate:fresh` manual selalu dengan `--drop-views`. Jangan menjalankan `php artisan config:cache` di lingkungan QA.

## Ngrok: hal yang sudah diatur

- **HTTPS dan proxy.** ngrok meneruskan HTTPS sebagai HTTP dengan header `X-Forwarded-*`. Aplikasi hanya mempercayai header itu dari `127.0.0.1` (`TRUSTED_PROXIES`), sehingga tautan, CSS, dan JS memakai `https://` alamat ngrok.
- **Cookie sesi dan CSRF.** Cookie dibuat `secure` otomatis karena permintaan dianggap HTTPS. Buka aplikasi hanya lewat alamat ngrok, bukan campur dengan `http://127.0.0.1:8000`, supaya cookie dan token formulir cocok. Kalau muncul "Halaman kedaluwarsa" (419), muat ulang halaman lalu kirim lagi.
- **Aset Vite.** Pakai `npm run build`. Selama `npm run dev` berjalan (ada berkas `public/hot`), halaman memuat aset dari `localhost:5173` dan tampil tanpa gaya di perangkat penguji.
- **Tautan bertanda tangan.** Tautan aktivasi tutor ditandatangani untuk alamat yang dipakai saat dibuat. Karena itu `APP_URL` harus sama dengan alamat ngrok.

## Setelah selesai

Hentikan `php artisan serve` dan ngrok (Ctrl+C di kedua terminal). Database `edulink_qa` boleh dibiarkan atau dihapus (`DROP DATABASE edulink_qa;`).
