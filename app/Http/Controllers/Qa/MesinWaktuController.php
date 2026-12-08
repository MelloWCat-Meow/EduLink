<?php

namespace App\Http\Controllers\Qa;

use App\Enums\StatusPembayaran;
use App\Http\Controllers\Controller;
use App\Models\Pembayaran;
use App\Models\PermintaanJadwalUlang;
use App\Models\Pesanan;
use App\Models\SesiPembelajaran;
use App\Services\MesinWaktuQa;
use Illuminate\Http\RedirectResponse;

/**
 * The time machine buttons on order pages and on /qa. Each one moves a time
 * into the past through MesinWaktuQa; the existing services do the rest.
 */
class MesinWaktuController extends Controller
{
    public function __construct(private MesinWaktuQa $mesin) {}

    public function majukanSesi(SesiPembelajaran $sesi): RedirectResponse
    {
        $this->mesin->majukanSesi($sesi);

        return back()->with('status', "Mode QA: sesi {$sesi->id_sesi} dimajukan ke beberapa menit lalu. Tutor sekarang bisa mencatat kehadirannya.");
    }

    public function majukanSemuaSesi(Pesanan $pesanan): RedirectResponse
    {
        $jumlah = $this->mesin->majukanSemuaSesi($pesanan);

        return back()->with('status', "Mode QA: {$jumlah} sesi dimajukan ke beberapa menit lalu. Tutor sekarang bisa mencatat semuanya.");
    }

    public function lewatkanKonfirmasi(SesiPembelajaran $sesi): RedirectResponse
    {
        $jumlah = $this->mesin->lewatkanBatasKonfirmasi($sesi);

        return back()->with('status', "Mode QA: batas 48 jam sesi {$sesi->id_sesi} dilewatkan. {$jumlah} sesi dikonfirmasi otomatis.");
    }

    public function lewatkanTahan(Pesanan $pesanan): RedirectResponse
    {
        $batal = $this->mesin->lewatkanBatasTahan($pesanan);

        return back()->with('status', $batal
            ? "Mode QA: batas 24 jam pesanan {$pesanan->id_pesanan} dilewatkan. Pesanan batal otomatis dan jadwal dilepas."
            : "Mode QA: batas 24 jam dilewatkan, tetapi pesanan {$pesanan->id_pesanan} tidak berubah.");
    }

    public function lewatkanJadwalUlang(PermintaanJadwalUlang $permintaan): RedirectResponse
    {
        $jumlah = $this->mesin->lewatkanBatasJadwalUlang($permintaan);

        return back()->with('status', "Mode QA: batas jadwal ulang dilewatkan. {$jumlah} pengajuan kedaluwarsa; sesi tetap di waktu semula.");
    }

    public function bayarTerlambat(Pembayaran $pembayaran): RedirectResponse
    {
        $hasil = $this->mesin->bayarTerlambat($pembayaran);

        return redirect()->route('pesanan.show', $hasil->id_pesanan)->with(
            $hasil->status === StatusPembayaran::Berhasil ? 'status' : 'galat',
            $hasil->status === StatusPembayaran::Berhasil
                ? 'Pembayaran berhasil.'
                : 'Mode QA: pembayaran dikirim setelah batas waktu, jadi ditolak dan pesanan dibatalkan otomatis.',
        );
    }
}
