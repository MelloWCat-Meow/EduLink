# EduLink Tutor

EduLink Tutor adalah layanan pemesanan guru les privat SD, SMP, dan SMA di Kota Jambi, dari PT EduLink Teknologi Indonesia. Orang tua mencari tutor terverifikasi, memesan slot mingguan, membayar lewat platform, lalu memantau sesi dan memberi ulasan. Tutor mendaftar (atau mengaktifkan akun kalau sudah mengajar di bimbel EduLink), diverifikasi tim akademik, lalu menerima pesanan, mencatat sesi, dan mencairkan pendapatan. Admin memverifikasi tutor, memantau pesanan, menangani keluhan, pengembalian dana, pencairan, dan laporan.

Dibangun dengan Laravel 13, Blade, dan Tailwind CSS 4, untuk tugas mata kuliah Arsitektur Sistem Perusahaan.

## Kebutuhan

- PHP 8.4 atau lebih baru, dengan ekstensi `bcmath`, `intl`, `pdo_mysql`, dan `fileinfo`
- Composer 2
- Node.js 20 atau lebih baru, dengan npm
- MySQL 8 atau MariaDB 10.6 ke atas

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buka `.env`, lalu isi koneksi database (`DB_CONNECTION=mysql`, `DB_DATABASE=edulink`, `DB_USERNAME`, `DB_PASSWORD`). Buat database kosong bernama `edulink`, kemudian:

```bash
php artisan migrate:fresh --seed --drop-views
php artisan storage:link
npm install
npm run build
```

`migrate:fresh --seed` menghapus semua tabel lalu mengisinya dengan data contoh. Jalankan ulang kapan saja untuk kembali ke kondisi awal. Tanggal dalam data contoh selalu relatif terhadap hari ini.

Sertakan `--drop-views` setiap kali menjalankan `migrate:fresh` secara manual. Database punya tiga view laporan, dan tanpa opsi itu `migrate:fresh` tidak menghapusnya. (`edulink:atur-ulang-data` sudah menyertakannya.) Untuk melihat isi view dari klien SQL:

```sql
SELECT * FROM v_tingkat_keberhasilan_pembayaran;
SELECT * FROM v_laporan_transaksi_harian ORDER BY tanggal; -- total_komisi - total_potongan = pendapatan bersih platform
SELECT * FROM v_rating_tutor ORDER BY rata_rating DESC;
```

Daftar view dan check constraint ada di [docs/daftar-tabel.md](docs/daftar-tabel.md).

## Menjalankan

Buka dua terminal:

```bash
php artisan serve
```

```bash
php artisan schedule:work
```

`schedule:work` menjalankan tugas terjadwal:

| Perintah | Jadwal | Fungsi |
|---|---|---|
| `edulink:lepas-penahanan` | setiap menit | Membatalkan pesanan yang tidak dijawab tutor atau tidak dibayar dalam 24 jam, dan melepas slotnya. |
| `edulink:jadwal-ulang-kedaluwarsa` | setiap menit | Menandai pengajuan jadwal ulang yang tidak dijawab sampai waktu sesi semula. |
| `edulink:konfirmasi-otomatis` | setiap jam | Mengonfirmasi otomatis sesi yang tidak dikonfirmasi atau disanggah orang tua dalam 48 jam setelah dicatat tutor. |
| `edulink:pengingat-sesi` | setiap hari 07.00 | Mengirim pengingat H-1 ke orang tua dan tutor, sekali per sesi. Tutor diingatkan kalau tautan meeting sesi besok belum diisi. |

Kalau `schedule:work` tidak berjalan (misalnya di Railway dengan satu service web saja), tugas-tugas itu tetap jalan:

- Pelepasan slot kedaluwarsa terjadi setiap kali halaman membaca pesanan atau jadwal.
- Tiga tugas lainnya dijalankan setelah halaman mana pun selesai dikirim, paling banyak sekali per menit (middleware `JalankanTugasTerjadwal`). Bedanya, pengingat H-1 terkirim saat ada kunjungan pertama, tidak tepat pukul 07.00, dan konfirmasi otomatis bisa terlambat sampai ada yang membuka aplikasi.

Semua tugas aman dijalankan lebih dari sekali, jadi cadangan ini tidak bentrok dengan `schedule:work`.

Email (tautan aktivasi, reset kata sandi, notifikasi penting) memakai mailer `log` dan tercatat di `storage/logs/laravel.log`.

## Layanan yang disimulasikan

EduLink versi Beta tidak tersambung ke layanan luar sungguhan. Perilaku di bawah ini sama di semua lingkungan (`local`, `production`, `testing`); tidak ada saklar untuk mematikannya.

- **Pembayaran.** Tidak ada payment gateway. Tombol **Bayar** di detail pesanan membuka halaman **Konfirmasi pembayaran** (`/pembayaran/{id}/konfirmasi`) yang menampilkan nomor pesanan, tutor, jumlah sesi, total, dan biaya layanan, dengan catatan "Simulasi pembayaran - tidak ada uang asli". **Konfirmasi pembayaran** menandai pesanan dibayar; **Gagalkan pembayaran** meniru pembayaran yang ditolak, dan orang tua bisa mencoba lagi sebelum batas waktu. Keduanya diproses oleh `PemrosesPembayaran`, layanan yang sama dengan webhook gateway, sehingga aturannya sama: pembayaran setelah batas waktu ditolak dan pesanannya dibatalkan, klik ganda tidak membuat pembayaran ganda, hanya orang tua pemilik pesanan yang bisa membayar, dan komisi dikunci saat pesanan dibayar.
- **Kode promo (CR-001).** Orang tua bisa mengisi **Kode promo (opsional)** saat memesan. Kode hanya berlaku untuk pesanan pertama (akun yang belum pernah membayar pesanan), sekali per akun, selama kode aktif, masih dalam masa berlaku, dan kuotanya belum habis. Potongan ditanggung platform: orang tua membayar harga normal − potongan, komisi tetap dihitung dari harga normal, dan bagian tutor tidak berubah. Pesanan yang ditolak, dibatalkan, atau kedaluwarsa sebelum dibayar tidak menghabiskan kuota maupun hak promo. Pengembalian dana mengembalikan jumlah yang benar-benar dibayar per sesi. Admin mengelola kode di **Kode promo** (`/admin/kode-promo`); seeder membuat `BIMBEL10` (10%, kuota 50, sampai akhir tahun depan) sekali saja, juga pada database yang sudah terisi.
- **Webhook gateway.** `POST /webhooks/payment` tetap ada untuk gateway yang disambungkan kelak dan diperiksa dengan tanda tangan HMAC (`APP_KEY`). Halaman pembayaran tidak memakainya.
- **Email.** Tautan aktivasi tutor internal dan tautan reset kata sandi dikirim lewat mailer yang dikonfigurasi (`log`), **dan** ditampilkan di layar setelah formulir dikirim, karena belum ada kotak masuk sungguhan. Tautan reset untuk akun admin tidak pernah ditampilkan di layar.
- **Layanan video.** Sesi online memakai tautan Google Meet, Zoom, atau layanan lain milik tutor sendiri, yang dibagikan tutor dari detail pesanan.

> **Peringatan.** Karena tautan reset ditampilkan di layar, siapa pun yang membuka alamat publik aplikasi bisa mengganti kata sandi akun orang tua atau tutor mana pun cukup dengan mengetahui emailnya. Ini diterima untuk versi Beta dengan data fiktif. Jangan dipakai untuk data pengguna sungguhan sebelum email asli tersambung. Akun admin tetap aman karena tautannya hanya ada di log.

### Mengambil tautan admin dari log email

```bash
# Tautan reset kata sandi terakhir
grep -oE 'https?://[^"<> ]*/lupa-kata-sandi/[^"<> ]*' storage/logs/laravel.log | tail -1 | sed 's/&amp;/\&/g'
```

Di Windows (PowerShell):

```powershell
(Select-String -Path storage\logs\laravel.log -Pattern 'https?://[^"<> ]*/lupa-kata-sandi/[^"<> ]*' -AllMatches).Matches.Value | Select-Object -Last 1 | ForEach-Object { $_ -replace '&amp;', '&' }
```

Di Railway, log ada di tab **Deployments → Logs** kalau `LOG_CHANNEL=stderr`.

## Mengatur ulang data

Untuk mengembalikan database ke data contoh (misalnya sebelum presentasi):

```bash
php artisan edulink:atur-ulang-data
```

Perintah ini menjalankan `migrate:fresh --seed`, sehingga **semua data dihapus**. Karena itu perintah meminta konfirmasi, dan di `APP_ENV=production` menolak berjalan kecuali diberi `--force` (opsi ini sekaligus melewati pertanyaan konfirmasi). Isinya: `migrate:fresh --seed --drop-views`, menghapus berkas dokumen tutor contoh yang lama, membersihkan cache, lalu mencetak akun contoh dan alamat halaman penting. Tanggal di data contoh dihitung dari saat perintah dijalankan, sehingga selalu ada sesi hari ini, tagihan yang masih punya sisa waktu bayar, dan sesi yang menunggu konfirmasi orang tua. Jalankan sebelum pukul 22.00 (setelah itu sesi "hari ini" tidak dibuat).

Naskah presentasi langkah demi langkah ada di [docs/skenario-presentasi.md](docs/skenario-presentasi.md).

## Deploy di Railway

`railway.json` menjalankan `php artisan migrate --force` lalu `php artisan db:seed --force` sebelum setiap deploy. Seeder hanya mengisi data contoh kalau tabel `akun_pengguna` masih kosong, jadi deploy ulang tidak menggandakan atau menimpa data pengguna (diuji di `SeederContohTest`).

Variabel env yang perlu diisi: `APP_KEY`, `APP_URL` (alamat Railway, dengan `https://`), `APP_ENV=production`, `APP_DEBUG=false`, `DB_*`, `TRUSTED_PROXIES=*`, `LOG_CHANNEL=stderr`, `MAIL_MAILER=log`, serta `EDULINK_ADDRESS`, `EDULINK_WHATSAPP`, `EDULINK_EMAIL_ADMIN`, dan `EDULINK_EMAIL_PRIVASI` bila ingin diganti.

Scheduler (opsional, karena ada cadangan di atas): buat service kedua dari repo yang sama dengan **Custom Start Command** `php artisan schedule:work` dan variabel env yang sama dengan service web.

Berkas yang diunggah tutor disimpan di `storage/app/private`. Tanpa **Volume** Railway yang dipasang di `/app/storage/app`, berkas itu hilang setiap deploy. Berkas yang hilang dibuka sebagai PDF berisi pemberitahuan "Berkas tidak ditemukan", bukan halaman galat.

### Presentasi lewat ngrok

1. Jalankan `php artisan serve`, lalu `ngrok http 8000`.
2. Di `.env`, isi `APP_URL` dengan alamat `https://....ngrok-free.app` dari ngrok dan `APP_DEBUG=false`. Alamat ngrok gratis berubah setiap kali ngrok dijalankan ulang, jadi perbarui `APP_URL` setiap kali.
   - `APP_DEBUG=false`: kalau terjadi galat, pengunjung melihat halaman galat biasa, bukan stack trace dan potongan kode.
3. Jalankan `npm run build`, **bukan** `npm run dev`. Selama dev server Vite berjalan, CSS dan JS diambil dari `localhost:5173`, yang tidak bisa dibuka dari perangkat lain, sehingga halaman tampil tanpa gaya.
4. Jalankan `php artisan optimize:clear` supaya perubahan `.env` terbaca.

Aplikasi mempercayai header `X-Forwarded-*` hanya dari proxy di mesin yang sama (`127.0.0.1`), yaitu agen ngrok, sehingga tautan, CSS, dan JS memakai `https`.

## Akun contoh

| Peran | Email | Kata sandi | Keadaan |
|---|---|---|---|
| Admin | admin@edulink.test | admin12345 | Admin Dewi Lestari |
| Orang tua | siti.aminah@edulink.test | orangtua123 | Anak: Nadia (SD) dan Raka (SMP); punya pesanan di semua status |
| Orang tua | budi.santoso@edulink.test | orangtua123 | Anak: Dimas (SMA) |
| Orang tua tanpa pesanan | agus.setiawan@edulink.test (dan orang tua lain dari `DataUjiTambahanSeeder`) | orangtua123 | Belum pernah memesan, jadi bisa mencoba kode promo `BIMBEL10` |
| Tutor terverifikasi | rina.marlina@edulink.test | tutor12345 | Permintaan baru, sesi lewat yang belum dicatat (pesanan online tanpa tautan meeting), sesi yang disanggah dan menunggu admin, saldo tersedia, dan dana ditahan; tidak ada pencairan menunggu, jadi bisa mengajukan saat demo |
| Tutor terverifikasi | andi.pratama@edulink.test | tutor12345 | Pesanan di semua status, sesi kemarin yang menunggu konfirmasi Budi, tautan Meet sudah diisi, saldo tersedia tanpa pengajuan menunggu |
| Tutor terverifikasi | dewi.anggraini@edulink.test | tutor12345 | Sesi hari ini (satu jam lagi saat data disiapkan), sesi yang dikonfirmasi otomatis, sesi besok dengan tautan Zoom khusus (untuk pengingat H-1) |
| Tutor internal | yusuf.hidayat@edulink.test | tutor12345 | Pengajuan pencairan Rp300.000 yang menunggu persetujuan admin |
| Tutor menunggu verifikasi | nurul.aisyah@edulink.test, bayu.firmansyah@edulink.test | tutor12345 | Halaman "Sedang diperiksa" |
| Tutor perlu perbaikan | intan.permata@edulink.test | tutor12345 | KTP ditolak dan profil diberi catatan |
| Tutor draf | galih.prakoso@edulink.test | tutor12345 | Pendaftaran belum dikirim |
| Tutor internal belum aktivasi | lestari.putri@edulink.test, rahmat.saputra@edulink.test | dibuat saat aktivasi | Aktivasi di `/aktivasi-tutor` |

## Skenario demo

Semua langkah lewat tampilan. Pakai dua jendela browser (atau satu jendela biasa dan satu jendela samaran) supaya bisa masuk sebagai dua peran sekaligus.

1. **Orang tua memesan.** Masuk sebagai Siti, buka **Cari tutor**, pilih Andi Pratama, lalu **Pesan**. Pilih anak Raka, mapel Bahasa Inggris SMP, slot Kamis 19.00 (sengaja dibiarkan kosong di data contoh), tanggal mulai, durasi, dan jumlah pertemuan. Periksa total, lalu konfirmasi.
2. **Tutor menerima.** Masuk sebagai Andi. Lonceng notifikasi menunjukkan permintaan baru, dan Beranda menampilkan hitung mundur batas menjawab. Buka pesanan, lalu **Terima pesanan** (atau **Tolak** dengan alasan).
3. **Orang tua membayar.** Kembali sebagai Siti, buka pesanan itu, pilih cara bayar, lalu **Bayar**. Di halaman **Konfirmasi pembayaran** periksa rinciannya, lalu tekan **Konfirmasi pembayaran** (simulasi, tidak ada uang asli). Status menjadi Dibayar, jadwal sesi dibuat, dan tombol **Chat tutor via WhatsApp** muncul.
4. **Tutor membagikan tautan meeting.** Sebagai Andi, buka pesanan itu, isi **Tautan meeting pesanan** dengan tautan Google Meet atau Zoom miliknya. Tautan bisa diganti khusus untuk satu sesi. Sebelum diisi, Siti melihat "Tutor belum membagikan tautan meeting".
5. **Jadwal ulang (opsional).** Di detail pesanan, salah satu pihak mengajukan jadwal ulang untuk sesi yang masih lebih dari 24 jam lagi; pihak lain menyetujui atau menolak.
6. **Tutor mencatat sesi.** Masuk sebagai Rina, buka **Sesi**. Ada sesi IPA SD Nadia yang sudah lewat dan belum dicatat. Pilih **Terlaksana** (atau **Siswa tidak hadir**), tulis catatan materi, lalu simpan. Sesi menunggu konfirmasi orang tua, dan bagian Rina untuk sesi itu tampil sebagai **Dana ditahan** di **Pendapatan**.
7. **Orang tua mengonfirmasi atau menyanggah.** Sebagai Siti, buka Beranda: kartu "Sesi menunggu konfirmasi Anda" menampilkan sisa waktunya. Klik **Konfirmasi sesi** (bisa juga langsung dari halaman notifikasi), atau **Sanggah** dengan alasan. Setelah dikonfirmasi, bagian Rina pindah dari dana ditahan ke **saldo tersedia**. Pesanan baru selesai saat semua sesinya dikonfirmasi.
8. **Admin memutuskan sanggahan.** Masuk sebagai admin, buka **Keluhan**. Ada sanggahan Siti atas sesi Rina sebelumnya (jenis "Sanggahan sesi"). Pilih **Sesi sah** atau **Sesi tidak sah** dengan alasan. Kalau tidak sah, biaya sesi itu masuk **Pengembalian dana** untuk Siti dan Rina tidak dibayar untuk sesi itu.
9. **Tutor mengajukan pencairan.** Kembali sebagai Rina, buka **Pendapatan**, ajukan pencairan sebesar saldo tersedia atau kurang. Dana ditahan tidak bisa dicairkan.
10. **Admin menyetujui.** Sebagai admin, buka **Pencairan dana**, setujui pengajuan Rina (pengajuan Yusuf juga sudah menunggu), lalu tandai dibayar setelah transfer.
11. **Ulasan.** Sebagai Siti, buka pesanan yang selesai (mis. Matematika SD dengan Rina), beri nilai dan komentar.
12. **Admin, lainnya.**
   - **Ringkasan:** komisi diakui per sesi yang dikonfirmasi pada periode itu, komisi ditahan, grafik, **Unduh CSV**, dan **Cetak**.
   - **Verifikasi tutor:** setujui Nurul, atau minta perbaikan.
   - **Pesanan:** batalkan pesanan yang sudah dibayar dengan alasan; biaya sesi yang belum dicatat otomatis masuk pengembalian dana.
   - **Kelola tutor** dan **Data pengguna:** ubah mata pelajaran, nonaktifkan atau aktifkan akun.

Alur pendaftaran tutor:

- **Eksternal:** daftar di `/daftar-tutor`, isi lima langkah, kirim, lalu admin menyetujui di **Verifikasi tutor**. Tutor itu kemudian tampil di `/tutor`.
- **Internal:** buka `/aktivasi-tutor` dengan `lestari.putri@edulink.test`, lalu buka tautan aktivasi yang tampil di layar (juga tercatat di log email), buat kata sandi, lengkapi tarif, kecamatan, dan jadwal, lalu kirim. Admin kemudian menyetujuinya.

## Branch pengujian QA

Branch ini dipakai untuk pengujian alur oleh QA lewat ngrok dan tidak di-merge ke `main` atau `dev`. Dengan `EDULINK_QA=true` (dan `APP_ENV` bukan `production`), aplikasi menampilkan pita QA dan panel `/qa`:
- ganti akun tanpa kata sandi;
- mesin waktu yang hanya menggeser waktu sesi atau batas waktu, lalu membiarkan aturan aplikasi mengubah status;
- tautan email terbaru;
- atur ulang data dan data uji siap pakai.

Tanpa `EDULINK_QA`, semua itu tidak ada dan `/qa` menjawab 404.

- Menyiapkan dan membagikan lewat ngrok: [docs/qa/menjalankan-untuk-qa.md](docs/qa/menjalankan-untuk-qa.md), atau langsung `bin/qa-mulai.sh https://alamat-ngrok` dengan `.env.qa` dari `.env.qa.example`.
- Langkah uji alur (1) sampai (10) beserta cabangnya: [docs/qa/alur-uji.md](docs/qa/alur-uji.md).

Siapa pun yang memegang alamat ngrok bisa masuk sebagai akun mana pun. Bagikan hanya ke penguji dan matikan tunnel setelah selesai.

## Test

```bash
php artisan test
```

Test memakai SQLite di memori, jadi tidak menyentuh database MySQL. Untuk menjalankan sebagian saja:

```bash
php artisan test --filter=JadwalUlang
php artisan test tests/Feature/Pesanan
```

## Dokumentasi lain

- [`docs/daftar-tabel.md`](docs/daftar-tabel.md): semua tabel dan kolom, ditandai mana yang dari ERD dan mana yang tambahan, beserta alasannya.
- [`docs/arsitektur.md`](docs/arsitektur.md): ERD, diagram status pesanan, konfirmasi sesi, dan verifikasi tutor, diagram komponen, serta perbedaan dengan rancangan arsitektur target.
- [`docs/skenario-presentasi.md`](docs/skenario-presentasi.md): naskah demo 12–15 menit beserta rencana cadangan.
- [`docs/checklist-uji-manual.md`](docs/checklist-uji-manual.md): halaman dan aksi yang perlu dicek sendiri di HP dan desktop.
- Kebijakan privasi dan syarat ketentuan ada di aplikasi: `/kebijakan-privasi` dan `/syarat-ketentuan`. Keduanya rancangan untuk tugas dan belum ditinjau ahli hukum.
