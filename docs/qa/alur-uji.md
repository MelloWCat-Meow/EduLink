# Alur uji EduLink Tutor (Mode QA)

Panduan untuk penguji. Seluruh alur, dari pesanan sampai laporan, bisa diselesaikan dalam satu sesi berkat **mesin waktu** Mode QA. Mesin waktu hanya menggeser waktu (waktu sesi, kapan sesi dicatat, batas 24 jam, batas jadwal ulang). Perubahan status tetap dilakukan aturan aplikasi yang sama dengan production, dan setiap pergeseran tercatat di linimasa pesanan dengan awalan **[Alat QA]**.

Cara menyiapkan lingkungannya ada di [menjalankan-untuk-qa.md](menjalankan-untuk-qa.md).

## Sebelum mulai

- Buka `https://<alamat-ngrok>/qa`. Semua akun ada di **Ganti akun cepat**; tekan **Masuk** untuk berpindah akun tanpa kata sandi.
- Kata sandi akun contoh (kalau ingin masuk lewat `/masuk`): admin `admin12345`, orang tua `orangtua123`, tutor `tutor12345`.
- Data rusak atau ingin mulai dari awal: panel → **Atur ulang data** (centang konfirmasi). Semua data dibuat ulang relatif terhadap hari ini, dan semua penguji keluar.
- Email tidak dikirim sungguhan. Tautan aktivasi dan atur ulang kata sandi terbaru tampil di panel, bagian **Tautan dari email terbaru**.
- Tombol mesin waktu ada di kotak kuning **Alat QA: mesin waktu** di detail pesanan (orang tua, tutor, dan admin) dan di panel. Tombol hanya muncul kalau cocok dengan keadaan pesanan.

### Akun yang sering dipakai

| Peran | Email | Keadaan awal |
|---|---|---|
| Admin | admin@edulink.test | Antrean verifikasi, keluhan, pencairan, pengembalian |
| Orang tua baru | agus.setiawan@edulink.test, hendri.gunawan@edulink.test, lina.marlina@edulink.test, mulyadi.hartono@edulink.test, novi.andriani@edulink.test, oktavianus.lubis@edulink.test | Belum pernah memesan: boleh memakai `BIMBEL10` |
| Orang tua | siti.aminah@edulink.test | Pesanan di semua status; menunggu pembayaran Rina; sesi disanggah |
| Orang tua | budi.santoso@edulink.test | Sesi kemarin dengan Andi menunggu konfirmasinya |
| Orang tua | ratna.sari@edulink.test | Pesanan dengan kode `QAHAMPIRHABIS` menunggu tutor |
| Orang tua | priska.damanik@edulink.test | Pesanan dibayar lalu dibatalkan admin; pengembalian menunggu diproses |
| Tutor | rina.marlina@edulink.test | Permintaan baru, sesi lewat belum dicatat, sanggahan, saldo tersedia, punya rekening |
| Tutor | andi.pratama@edulink.test | Permintaan baru, pesanan menunggu pembayaran Budi |
| Tutor | dewi.anggraini@edulink.test | Sesi hari ini dan besok |
| Pendaftar | nurul.aisyah@edulink.test | Menunggu verifikasi |
| Pendaftar | bayu.firmansyah@edulink.test | Pendaftaran ditolak (data QA) |
| Pendaftar | intan.permata@edulink.test | Perlu perbaikan |
| Pendaftar | galih.prakoso@edulink.test | Draf |

### Kode promo

| Kode | Keadaan | Hasil yang diharapkan |
|---|---|---|
| `BIMBEL10` | Aktif, 10%, kuota 50 | Diterima untuk orang tua baru |
| `QAHAMPIRHABIS` | Aktif, 20%, sisa 1 dari kuota 2 | Diterima sekali, lalu "sudah habis kuotanya" |
| `QAKEDALUWARSA` | Masa berlaku sudah lewat | "sudah berakhir pada …" |
| `QANONAKTIF` | Dinonaktifkan admin | "sedang tidak aktif" |

## Alur utama (1) sampai (10)

Satu pesanan dari awal sampai uang tutor dicairkan. Contoh memakai Agus dan Rina; tutor lain juga bisa.

| # | Akun | Langkah | Tombol QA | Yang harus terlihat |
|---|---|---|---|---|
| 1 | Agus | **Cari tutor** → Rina Marlina → **Pesan tutor ini**. Pilih anak, mapel yang sesuai jenjangnya, slot, tanggal mulai, 2 pertemuan, kode promo `BIMBEL10` → **Periksa pesanan** → **Konfirmasi pesanan**. | Tanggal mulai boleh **hari ini** kalau harinya sama dengan slot. | Periksa pesanan: harga normal, potongan 10%, total yang harus dibayar. Setelah konfirmasi: pesanan "Menunggu konfirmasi tutor", hitung mundur 24 jam. |
| 2 | Rina | **Pesanan** → buka pesanan Agus → **Terima pesanan** (atau **Tolak** dengan alasan, lihat cabang). | – | Status "Menunggu pembayaran"; Agus mendapat notifikasi berisi tagihan setelah potongan. |
| 3 | Agus | Detail pesanan → pilih cara bayar → **Bayar** → **Konfirmasi pembayaran**. | – | Halaman konfirmasi: "Simulasi pembayaran - tidak ada uang asli", harga normal, potongan, total dibayar. Setelah itu status "Dibayar", jadwal sesi terbentuk, riwayat **Pembayaran** menampilkan harga normal, potongan, dibayar. |
| 4 | Rina | Detail pesanan → isi **Tautan meeting pesanan** (`https://meet.google.com/...`) → **Bagikan tautan**. Opsional: **Ajukan jadwal ulang** untuk sesi yang masih lebih dari 24 jam lagi, lalu Agus menyetujui atau menolaknya. | **Lewatkan batas jadwal ulang** (kalau pengajuan dibiarkan). | Agus melihat tautan meeting. Pengajuan yang dilewatkan berstatus kedaluwarsa dan sesi tetap di waktu semula. |
| 5 | Rina | Detail pesanan → **Majukan sesi … ke sekarang** (atau **Majukan semua sesi**). Lalu menu **Sesi** → pilih **Terlaksana** atau **Siswa tidak hadir** → simpan. | Majukan sesi / Majukan semua sesi | Sesi bisa dicatat; statusnya "Menunggu konfirmasi orang tua". Di **Pendapatan**, bagian Rina tampil sebagai dana ditahan. |
| 6 | Agus | Beranda atau detail pesanan → **Konfirmasi sesi**, atau **Sanggah** dengan alasan, atau diam. | Diam: **Anggap … dicatat >48 jam lalu** | Dikonfirmasi oleh orang tua, atau "Dikonfirmasi otomatis" oleh sistem. Disanggah: lanjut ke langkah 7. |
| 7 | Admin | **Keluhan** → sanggahan sesi Agus → **Putuskan sanggahan sesi**: **Sesi sah** atau **Sesi tidak sah** dengan alasan. | – | Sah: sesi menjadi hak tutor. Tidak sah: muncul di **Pengembalian dana** sebesar yang dibayar Agus untuk sesi itu (setelah potongan), dan tutor tidak dibayar untuk sesi itu. |
| 8 | Agus | Setelah semua sesi tuntas, buka pesanan → beri **Ulasan** (nilai dan komentar). | Ulangi langkah 5–6 untuk sesi berikutnya. | Status "Selesai" otomatis saat sesi terakhir tuntas; jadwal Rina kembali tersedia; ulasan tampil di profil Rina. |
| 9 | Rina → Admin | Rina: **Pendapatan** → saldo tersedia → **Ajukan pencairan**. Admin: **Pencairan dana** → **Setujui** → **Tandai dibayar**. | – | Saldo Rina = bagian tutor (harga normal − komisi), tidak berkurang karena promo. Setelah disetujui, saldo berkurang; Rina mendapat notifikasi. |
| 10 | Admin | **Ringkasan** (periode bulan ini) → **Unduh CSV** → **Cetak**. **Kode promo**: BIMBEL10 terpakai bertambah 1. | – | Transaksi berhasil (setelah potongan), Pendapatan komisi (dari harga normal), Potongan promo, Pendapatan komisi bersih (bisa negatif, bertanda minus). |

## Cabang alur

| Cabang | Akun | Langkah | Tombol QA | Yang harus terlihat |
|---|---|---|---|---|
| Tutor menolak | Tutor | Permintaan baru → **Tolak** dengan alasan. | – | Pesanan "Ditolak", slot tersedia lagi, orang tua mendapat notifikasi. Kode promo yang dipakai kembali bisa dipakai. |
| Tutor diam 24 jam | Admin atau orang tua | Buka pesanan "Menunggu konfirmasi tutor". | **Lewatkan batas 24 jam** | Pesanan "Batal", linimasa "Kedaluwarsa. Tutor tidak menjawab dalam 24 jam.", slot dilepas. |
| Orang tua tidak membayar | Orang tua | Pesanan "Menunggu pembayaran" (mis. Siti dengan Rina). | **Lewatkan batas 24 jam** | "Batal", "Pembayaran tidak diterima dalam 24 jam". |
| Pembayaran gagal | Orang tua | Bayar → **Gagalkan pembayaran** → bayar lagi. | – | Percobaan pertama "Gagal"; pesanan tetap menunggu pembayaran; percobaan kedua berhasil. |
| Pembayaran terlambat | Orang tua | Bayar → di halaman konfirmasi tekan **Simulasikan pembayaran terlambat**. | Simulasikan pembayaran terlambat | Pembayaran "Gagal", pesanan "Batal" otomatis, tanpa komisi. |
| Sanggahan sah | Orang tua → admin | Langkah 6 **Sanggah**, langkah 7 **Sesi sah**. | – | Sesi menjadi hak tutor; masuk saldo tersedia. |
| Sanggahan tidak sah | Orang tua → admin | Langkah 6 **Sanggah**, langkah 7 **Sesi tidak sah**. | – | Pengembalian dana sebesar yang dibayar untuk sesi itu; admin menandainya selesai di **Pengembalian dana**. |
| Pembatalan admin | Admin | **Pesanan** → pesanan "Dibayar" → batalkan dengan alasan. | – | Sesi yang belum dicatat masuk pengembalian dana (jumlah yang dibayar, setelah potongan). Contoh siap pakai: pesanan Priska. |
| Kode promo ditolak | Siti, Ratna, orang tua baru | Pesan dengan kode `BIMBEL10` (Siti), kode salah ketik, `QAKEDALUWARSA`, `QANONAKTIF`, `QAHAMPIRHABIS` dua kali (dua orang tua baru), atau kode kedua oleh akun yang sudah memakai kode. | – | Pesan jelas di bawah isian kode: "hanya untuk pesanan pertama", "tidak dikenal", "sudah berakhir", "tidak aktif", "sudah habis kuotanya", "sudah memakai kode promo". |
| Tugas terjadwal | Siapa saja | Panel → **Jalankan tugas terjadwal sekarang**. | Jalankan tugas terjadwal | Ringkasan jumlah per tugas: pesanan kedaluwarsa, jadwal ulang kedaluwarsa, sesi dikonfirmasi otomatis, pengingat terkirim. |
| Verifikasi tutor | Admin | **Verifikasi tutor** → Nurul → setujui atau minta perbaikan. | – | Nurul tampil di pencarian setelah disetujui. Bayu (ditolak) dan Intan (perlu perbaikan) melihat halaman status masing-masing. |
| Aktivasi tutor internal | Tamu | `/aktivasi-tutor` dengan `lestari.putri@edulink.test`. | Tautan di panel | Tautan tampil di layar dan di panel; buka, buat kata sandi, lengkapi profil. |

## Titik awal siap pakai

Tidak perlu memulai dari nol untuk setiap tahap. Setelah **Atur ulang data** tersedia:

| Tahap | Di mana |
|---|---|
| Menunggu konfirmasi tutor | Siti → Rina (MTK SD) dan Siti → Andi (Bahasa Inggris SMP); Ratna dengan `QAHAMPIRHABIS` |
| Menunggu pembayaran | Siti → Rina (Matematika SMP, satu percobaan gagal); Budi → Andi (Bahasa Inggris SMA) |
| Dibayar, sesi mendatang | Siti → Andi (Bahasa Inggris SMP); Dewi (sesi hari ini dan besok) |
| Sesi perlu dicatat | Rina, menu **Sesi** (IPA SD Nadia) |
| Sesi menunggu konfirmasi orang tua | Budi → Andi (sesi kemarin) |
| Sesi disanggah, keluhan terbuka | Siti → Rina (IPA SD); admin **Keluhan** |
| Selesai tanpa ulasan | Siti → Rina (Matematika SD) |
| Ditolak, dibatalkan | Daftar pesanan Siti dan Budi |
| Pengembalian dana menunggu | Admin **Pengembalian dana** (pesanan Priska) |
| Saldo tersedia, pencairan menunggu | Rina (**Pendapatan**); pengajuan Yusuf Hidayat (tutor internal tanpa akun) menunggu di admin **Pencairan dana** |

## Yang tidak bisa dipercepat

- **Pengingat H-1** dikirim untuk sesi besok. Mesin waktu tidak memundurkan sesi ke "besok"; uji dengan sesi Dewi besok lewat **Jalankan tugas terjadwal**.
- **Jadwal ulang** tetap hanya bisa diajukan untuk sesi yang masih lebih dari 24 jam lagi, ke waktu baru paling cepat 24 jam lagi. Pakai sesi kedua atau berikutnya dari pesanan mingguan.
- **Batas pengiriman ulang email** (satu tautan atur ulang per menit per akun) dan pembatasan percobaan masuk tetap berlaku.
- **Umur tautan** aktivasi dan atur ulang (60 menit) dihitung dengan jam sungguhan.
