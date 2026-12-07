# Status proyek EduLink Tutor v0.9 Beta

Kondisi per 22 November 2026, branch `feature/finishing_demo` (commit `824c3b1`). Dokumen ini merangkum sejauh mana versi Beta memenuhi rancangan sistem, untuk dosen dan tim.

## 1. Gambaran singkat

EduLink Tutor adalah aplikasi web yang mempertemukan orang tua di Kota Jambi dengan guru les privat SD, SMP, dan SMA, secara online atau tutor datang ke rumah. Orang tua mencari dan memesan tutor, membayar lewat platform, lalu mengonfirmasi setiap sesi. Tutor mendaftar dan diverifikasi, mencatat sesi, dan mencairkan pendapatannya. Admin memverifikasi tutor, menangani keluhan, dan melihat laporan.

**Stack** (dari `php artisan about`):
- Laravel 13.43, PHP 8.5.12, Composer 2.11, MySQL;
- Blade dan Tailwind CSS v4 lewat Vite;
- session, cache, dan queue di database; mail driver `log`;
- zona waktu Asia/Jakarta.

**Angka proyek** (tanpa `vendor` dan `node_modules`):

| Ukuran | Jumlah |
|---|---|
| Route aplikasi | 125 (40 admin termasuk 7 untuk kode promo, 40 bernama `tutor.*` termasuk pencarian dan pendaftaran tutor, 45 lainnya untuk publik, orang tua, autentikasi, pembayaran, dan webhook) |
| Model Eloquent | 21 |
| Migration | 29 (termasuk check constraint, view laporan, dan kode promo) |
| Tabel database | 31 (15 dari ERD awal, 10 tambahan aplikasi termasuk `kode_promo`, 6 bawaan Laravel), 3 view laporan, 12 check constraint (MySQL/MariaDB) |
| Kelas layanan (`app/Services`) | 22 |
| Controller | 48 |
| Enum status | 20 |
| Perintah Artisan | 5 (4 terjadwal, plus `edulink:atur-ulang-data`) |
| View Blade | 132 |
| Test otomatis | 423 test, 2.747 assertion (10 di antaranya khusus MySQL/MariaDB) |
| Baris kode | ±10.700 PHP aplikasi (`app`), ±6.000 Blade, ±770 CSS/JS, ±2.350 database (migration, seeder, factory), ±5.800 test |

## 2. Pemetaan ke rancangan sistem

Keterangan: ✅ selesai · 🟡 sebagian atau disimulasikan · ⬜ belum.

### Modul aplikasi

| Modul | Status | Implementasi | Catatan |
|---|---|---|---|
| MD01 Registrasi dan Autentikasi | ✅ | `/daftar`, `/masuk`, lupa dan ganti kata sandi; middleware `peran` (ortu, tutor, admin) dan policy | Login email + kata sandi, dibatasi per IP. SSO tidak ada (lihat bagian komponen). |
| MD02 Registrasi dan Verifikasi Tutor | ✅ | `/daftar-tutor` (5 langkah), `/aktivasi-tutor` untuk tutor internal, admin **Verifikasi tutor** | Unggah ijazah/KTP/sertifikat ke disk privat; admin menyetujui, meminta perbaikan per bagian, atau menolak; riwayat verifikasi tercatat. |
| MD03 Pengelolaan Profil Tutor | ✅ | Area tutor **Profil** | Kompetensi, pengalaman, pendidikan, tarif, kecamatan, foto, mode layanan. Mata pelajaran hanya diubah admin (sudah diverifikasi). |
| MD04 Jadwal dan Ketersediaan | ✅ | Area tutor **Jadwal**; `AlurPesanan` | Slot mingguan; tersedia → ditahan → terisi, dilepas saat ditolak/batal/selesai/kedaluwarsa 24 jam. |
| MD05 Pencarian Tutor | ✅ | `/tutor` | Filter mapel, jenjang, kecamatan, rentang tarif, rating minimal; urut menurut rating. Hanya tutor terverifikasi dengan profil lengkap. |
| MD06 Pemesanan | ✅ | `/tutor/{tutor}/pesan`, **Pesanan saya**, area tutor **Pesanan** | Periksa lalu konfirmasi; tutor menerima/menolak dalam 24 jam; pembatalan oleh orang tua, tutor, admin, atau otomatis. |
| MD07 Pembayaran | 🟡 | `PemrosesPembayaran`, halaman **Konfirmasi pembayaran**, `POST /webhooks/payment`, menu **Pembayaran**, **Kode promo** (CR-001) | Inisiasi, potongan kode promo untuk pesanan pertama (ditanggung platform; tagihan = harga − potongan), konfirmasi di halaman pembayaran simulasi (aktif di semua lingkungan, termasuk production), webhook bertanda tangan HMAC untuk gateway kelak, idempoten, pembayaran terlambat ditolak, riwayat. Gateway-nya disimulasikan: tidak ada uang asli. |
| MD08 Komisi dan Biaya Layanan | ✅ | Admin **Komisi**, tabel `komisi_biaya_layanan` | Persentase diatur admin, dikunci saat pesanan dibayar, dihitung dari harga sebelum potongan promo; diakui per sesi saat sesi dikonfirmasi. Laporan menampilkan potongan promo dan komisi bersih. |
| MD09 Pencairan Dana Tutor | 🟡 | Tutor **Pendapatan**, admin **Pencairan dana** | Saldo tersedia dan dana ditahan per sesi; pengajuan dibatasi saldo; admin menyetujui lalu menandai dibayar. Transfer bank dilakukan dan dicatat manual. |
| MD10 Pelaksanaan Sesi | 🟡 | Tutor **Sesi**, detail pesanan, `KonfirmasiSesi` | Catat "Terlaksana"/"Siswa tidak hadir", konfirmasi atau sanggah orang tua, konfirmasi otomatis 48 jam, jadwal ulang. Sesi online memakai tautan Meet/Zoom dari tutor, bukan layanan video sendiri. |
| MD11 Rating dan Ulasan | ✅ | Detail pesanan selesai, tutor **Ulasan**, admin **Ulasan** | Satu ulasan per pesanan selesai; rata-rata hanya dari ulasan yang ditampilkan; moderasi dengan alasan. |
| MD12 Penanganan Keluhan | ✅ | **Keluhan** (ortu, tutor, admin) | Baru → diproses → selesai dengan tanggapan; sanggahan sesi otomatis menjadi keluhan yang diputuskan admin. |
| MD13 Notifikasi | 🟡 | Lonceng notifikasi, `Pemberitahu`, email | Notifikasi dalam aplikasi + email untuk kejadian penting (email ke log). Push notification tidak ada; WhatsApp diganti tombol `wa.me`. Pengingat H-1 terjadwal. |
| MD14 Integrasi EduManage | ⬜ | – | Sengaja tidak diimplementasikan di Beta. Tutor internal diisi dari seeder dan mengaktifkan akun sendiri. |
| MD15 Pelaporan dan Analitik | ✅ | Admin **Ringkasan** | Transaksi, pendapatan komisi diakui, komisi ditahan, pesanan per status, grafik harian, ekspor CSV, halaman cetak/PDF. Belum ada analitik lintas aplikasi. |
| MD16 Administrasi dan Monitoring | ✅ | Admin **Pesanan**, **Ulasan**, **Komisi**, **Data pengguna**, **Kelola tutor**, **Pengembalian dana** | Monitoring pesanan dengan linimasa, moderasi ulasan, pengaturan komisi, nonaktif akun dengan alasan, ubah mapel tutor. Monitoring server tidak ada. |

### Proses bisnis target

| Proses | Status | Catatan |
|---|---|---|
| T1 Registrasi dan verifikasi tutor | ✅ | Eksternal (formulir 5 langkah → verifikasi) dan internal (aktivasi → lengkapi → verifikasi). |
| T2 Pencarian dan pemesanan tutor | ✅ | Termasuk penahanan slot dan batas waktu 24 jam di setiap langkah. |
| T3 Pembayaran dan penyelesaian komisi | 🟡 | Alur lengkap dan uang dihitung per sesi; berjalan di production. Gateway (diganti halaman konfirmasi pembayaran simulasi) dan transfer disimulasikan. |
| T4 Pelaksanaan pembelajaran | 🟡 | Catat, konfirmasi, sanggah, jadwal ulang lengkap; video diganti tautan dari tutor. |
| T5 Rating, ulasan, dan keluhan | ✅ | Termasuk sanggahan sesi dan putusan admin (sah atau tidak sah dengan pengembalian dana). |
| T6 Pelaporan terpadu | 🟡 | Laporan dalam aplikasi Tutor; belum terpadu dengan EduManage. |

### Komponen arsitektur yang disimulasikan atau diganti

| Komponen target | Pengganti di Beta |
|---|---|
| Payment gateway | Halaman **Konfirmasi pembayaran** ("Simulasi pembayaran - tidak ada uang asli"), aktif di semua lingkungan. Halaman ini memanggil `PemrosesPembayaran` yang sama dengan webhook bertanda tangan HMAC, jadi aturan bisnisnya sama dengan gateway sungguhan. |
| Layanan video pembelajaran | Tautan Google Meet/Zoom yang dibagikan tutor per pesanan, bisa diganti per sesi; pengingat H-1 menegur tutor yang belum mengisi. |
| Notifikasi WhatsApp | Tombol tautan `wa.me` antara orang tua dan tutor untuk pesanan yang dibayar; notifikasi lain lewat aplikasi dan email. |
| Transfer dana | Admin mencatat pencairan (disetujui → dibayar) dan pengembalian (perlu diproses → selesai) setelah transfer manual. |
| SSO / Identity Provider | Login lokal per aplikasi dengan peran dan policy Laravel. |
| API Gateway | Tidak ada; satu-satunya endpoint untuk sistem luar adalah webhook pembayaran. |
| Integrasi EduManage | Tidak ada; data pengajar internal dari seeder. |
| Pemisahan dev/staging/production | Lokal dan satu deploy production di Railway dengan perilaku yang sama; test berjalan di SQLite in-memory. |
| Email | Mailer `log`; tautan aktivasi dan reset kata sandi juga ditampilkan di layar (kecuali reset akun admin). |
| Scheduler | `schedule:work` lokal; di Railway, tugas terjadwal juga dijalankan setelah kunjungan halaman (paling banyak sekali per menit) bila service scheduler tidak ada. |

## 3. Fitur tambahan di luar rancangan awal

- Konfirmasi sesi oleh orang tua (48 jam, otomatis kalau diam), sanggahan, dan putusan admin.
- Dana ditahan per sesi dan pengakuan komisi per sesi pada periode konfirmasi.
- Pengembalian dana per sesi (pembatalan admin dan sesi tidak sah).
- Jadwal ulang sesi (maks. 2 kali, persetujuan pihak lain, kedaluwarsa otomatis).
- Penahanan slot dengan batas waktu 24 jam dan pelepasan otomatis.
- Nonaktif akun dengan alasan, termasuk pembatalan otomatis pesanan yang masih ditahan.
- Lupa kata sandi dan ganti kata sandi; sesi lain berakhir saat kata sandi berubah.
- Kebijakan Privasi dan Syarat & Ketentuan, dengan bukti persetujuan dan versinya.
- Rekening pencairan terenkripsi dan ditampilkan tersamar.
- Ekspor CSV dan halaman cetak laporan.
- Linimasa status pesanan, verifikasi tutor, dan status akun.
- `edulink:atur-ulang-data` untuk mengembalikan data contoh (menolak berjalan di production tanpa `--force`).

## 4. Kualitas dan pengujian

**Test per area** (termasuk variasi data provider):

| Area | Test |
|---|---|
| Pesanan, pembayaran, sesi, saldo, uang promo (`Feature/Pesanan`) | 80 |
| Tutor: pendaftaran, verifikasi, dasbor (`Feature/Tutor`) | 68 |
| Orang tua, termasuk konfirmasi pembayaran dan kode promo (`Feature/Ortu`) | 71 |
| Autentikasi dan kata sandi (`Feature/Auth`) | 45 |
| Admin, termasuk halaman Kode promo (`Feature/Admin`) | 46 |
| Check constraint dan view laporan (`Feature/Database`) | 14 |
| Data contoh, seeder idempoten, dan `atur-ulang-data` | 27 |
| Notifikasi | 21 |
| Pesan validasi berbahasa Indonesia | 10 |
| Nomor WhatsApp (unit) | 13 |
| Landing, footer, halaman galat, persetujuan, tugas terjadwal, contoh | 28 |
| **Total** | **423** |

**Hasil verifikasi teknis** (7 Desember 2026, setelah CR-001):

| Pemeriksaan | Hasil |
|---|---|
| `php artisan test` | 413 lolos, 10 dilewati (khusus MySQL), 0 gagal (2.747 assertion). Di MariaDB: `CheckConstraintTest`, `ViewLaporanTest`, dan test kode promo lolos semua. |
| `vendor/bin/pint --test` | Bersih |
| `npm run build` | Berhasil |
| `migrate:fresh --seed` | Berhasil; `edulink:atur-ulang-data --force` dua kali berturut-turut di MariaDB lokal juga berhasil |
| `migrate:rollback` sampai habis, lalu `migrate` | Berhasil, juga dengan data demo terisi. (`down()` migration `2026_11_20_140001` kini mengisi `tarif`/`lokasi` yang kosong sebelum kolomnya kembali `NOT NULL`.) |
| Route | 125 route aplikasi; semua nama route yang dirujuk view dan kode ada |
| Scheduler | 4 perintah terdaftar: lepas-penahanan (setiap menit), jadwal-ulang-kedaluwarsa (setiap menit), konfirmasi-otomatis (setiap jam), pengingat-sesi (07.00); cadangan saat kunjungan halaman untuk host tanpa scheduler |

**Belum diuji:**
- Tampilan di browser sungguhan (HP dan desktop) belum diperiksa. Daftar pemeriksaan manualnya ada di [checklist-uji-manual.md](checklist-uji-manual.md).
- Tidak ada test browser (Dusk).
- Aksesibilitas baru diperiksa secara statis: semua input punya label dan gambar punya `alt`.
- Diagram Mermaid di [arsitektur.md](arsitektur.md) belum dilihat hasil rendernya.
- Pengiriman email sungguhan tidak diuji (mailer `log`).
- Belum ada uji beban.

## 5. Keterbatasan Beta dan rencana berikutnya

Diurutkan menurut prioritas:

1. **Integrasi payment gateway sungguhan** (mis. Midtrans/Xendit) di belakang kontrak webhook yang sudah ada, plus mode sandbox.
2. **Penguatan keamanan untuk akses publik:**
   - tautan reset kata sandi dan aktivasi kini selalu tampil di layar karena belum ada email sungguhan, sehingga akun orang tua dan tutor bisa diambil alih oleh siapa pun yang tahu emailnya (tautan reset admin tidak pernah ditampilkan); sebelum ada pengguna sungguhan, kirim lewat email asli dan hentikan penampilan di layar;
   - `APP_DEBUG=false` di setiap lingkungan publik;
   - kata sandi admin yang kuat (akun demo masih memakai kata sandi sederhana).
3. **Pengiriman email sungguhan** (SMTP/layanan email) dan, bila anggaran ada, WhatsApp Business API untuk pengingat.
4. **Integrasi EduManage** untuk data pengajar internal dan siswa, lalu SSO antar-aplikasi EduLink.
5. **Lingkungan staging dan production terpisah,** deploy otomatis, backup database, dan monitoring error.
6. **Test browser (Dusk)** untuk alur utama, serta pemeriksaan aksesibilitas dengan pembaca layar.
7. **Analitik lanjutan:** retensi orang tua, tingkat konfirmasi sesi, waktu respons tutor.

## 6. Riwayat pengembangan

| Tanggal | Tahap | Commit penting |
|---|---|---|
| 18 Nov 2026 | Inisialisasi proyek Laravel dan Vite | `213d602`, `ad62d34`, `10b817c` |
| 19–20 Nov 2026 | Landing page, lalu gaya "buku tulis" | `3fc8ec3`, `b815428` (PR #2) |
| 20 Nov 2026 | Halaman autentikasi | `625999a`, `6ab3ea1` |
| 20 Nov 2026 | Data marketplace, alur status pesanan, dasbor orang tua dan admin | `ded6fbd`, `4e912cb`, `7dbd60e` |
| 20–21 Nov 2026 | Pendaftaran dan verifikasi tutor, aktivasi internal, dasbor tiap peran | `423e672`, `4b7a652`, `530600a` (PR #3) |
| 21 Nov 2026 | Fitur krusial: pembayaran, sesi, jadwal ulang, pengembalian, notifikasi, WhatsApp, laporan; tampilkan kata sandi | `1d64b82` (PR #4), `d24c74d` (PR #5) |
| 22 Nov 2026 | Konfirmasi sesi, dana ditahan, tautan meeting dari tutor | `df09221` |
| 22 Nov 2026 | Perbaikan seeder, ngrok, favicon; penggabungan kembali fitur konfirmasi sesi | `a1c3cd8`, `20b79b5`, `a30e3f8`, `7d1aec9` |
| 22 Nov 2026 | Finishing Beta: perintah penyiapan data, dokumen arsitektur dan presentasi | `5e0a2be`, `824c3b1` (PR #7 ke `dev`) |
| Des 2026 | Pembayaran simulasi aktif di production, saklar simulasi dihapus, `atur-ulang-data`, cadangan scheduler untuk Railway | PR #20 |
| 7 Des 2026 | CR-001 kode promo diskon pesanan pertama (tabel `kode_promo`, potongan di pesanan, halaman admin, laporan komisi bersih) | (belum di-commit) |

Catatan repositori: `origin/dev` sudah memuat semua isi branch aktif. `origin/main` masih di commit 18 November (hanya kerangka Laravel); belum ada PR dari `dev` ke `main`.
