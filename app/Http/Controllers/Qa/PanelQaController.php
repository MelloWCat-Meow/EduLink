<?php

namespace App\Http\Controllers\Qa;

use App\Enums\Peran;
use App\Enums\StatusJadwalUlang;
use App\Enums\StatusKonfirmasiSesi;
use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Listeners\CatatTautanQa;
use App\Models\AkunPengguna;
use App\Models\PermintaanJadwalUlang;
use App\Models\Pesanan;
use App\Models\SesiPembelajaran;
use App\Services\MesinWaktuQa;
use Database\Seeders\DataQaSeeder;
use Database\Seeders\TutorSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The /qa panel: quick account switch, data reset, the latest emailed links,
 * and shortcuts to the time machine. Behind PastikanModeQa only.
 */
class PanelQaController extends Controller
{
    /**
     * Passwords of the sample accounts, by role.
     *
     * @var array<string, string>
     */
    public const KATA_SANDI = [
        'Admin' => 'admin12345',
        'Orang tua' => 'orangtua123',
        'Tutor' => TutorSeeder::KATA_SANDI,
    ];

    public function index(): View
    {
        return view('qa.panel', [
            'daftarAkun' => AkunPengguna::query()->with('tutor')->withCount('siswa')->orderBy('peran')->orderBy('id_akun')->get()->groupBy(fn (AkunPengguna $akun): string => $akun->peran->value),
            'pesananBerjalan' => Pesanan::query()
                ->whereIn('status', [StatusPesanan::MenungguKonfirmasiTutor, StatusPesanan::MenungguPembayaran, StatusPesanan::Dibayar])
                ->with(['siswa.wali', 'tutor', 'promo'])
                ->withCount(['sesi as sesi_belum_dicatat' => fn ($sesi) => $sesi->whereNull('kehadiran')->whereNull('id_pengembalian')])
                ->latest()
                ->limit(40)
                ->get(),
            'sesiMenunggu' => SesiPembelajaran::query()->where('status_konfirmasi', StatusKonfirmasiSesi::MenungguKonfirmasi)->with('pesanan.siswa.wali', 'pesanan.tutor')->orderBy('dicatat_pada')->get(),
            'jadwalUlang' => PermintaanJadwalUlang::query()->where('status', StatusJadwalUlang::Menunggu)->with('sesi.pesanan.tutor')->orderBy('waktu_lama')->get(),
            'tautan' => CatatTautanQa::terbaru(),
            'kataSandi' => self::KATA_SANDI,
            'peranLabel' => [Peran::Admin->value => 'Admin', Peran::Ortu->value => 'Orang tua', Peran::Tutor->value => 'Tutor'],
        ]);
    }

    /**
     * Signs in as any account without its password.
     */
    public function masuk(Request $request, AkunPengguna $akun): RedirectResponse
    {
        Auth::login($akun);
        $request->session()->regenerate();

        return redirect()->route($akun->peran->homeRoute())->with('status', "Mode QA: masuk sebagai {$akun->nama} ({$akun->kontak}).");
    }

    /**
     * The same reset as php artisan edulink:atur-ulang-data, then the QA data.
     */
    public function aturUlang(Request $request): RedirectResponse
    {
        $request->validate(['yakin' => ['accepted']], ['yakin.accepted' => 'Centang dulu bahwa semua data akan dihapus.']);

        Auth::logout();

        if (Artisan::call('edulink:atur-ulang-data', ['--force' => true]) !== 0) {
            return redirect()->route('qa.panel')->with('galat', 'Atur ulang data gagal. Jalankan php artisan edulink:atur-ulang-data di terminal untuk melihat pesannya.');
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('qa.panel')->with('status', 'Data diatur ulang: data contoh dan data QA dibuat ulang, relatif terhadap hari ini. Semua akun sudah keluar.');
    }

    /**
     * Adds the QA data to the current database. Safe to press more than once.
     */
    public function siapkanData(): RedirectResponse
    {
        $dibuat = DataQaSeeder::jalankan();

        return redirect()->route('qa.panel')->with('status', $dibuat ? 'Data QA ditambahkan.' : 'Data QA sudah ada; tidak ada yang ditambahkan. Pakai "Atur ulang data" untuk membuat ulang semuanya.');
    }

    public function tugas(MesinWaktuQa $mesin): RedirectResponse
    {
        return back()->with('status', 'Tugas terjadwal dijalankan.')->with('hasil_tugas', $mesin->jalankanTugas());
    }
}
