<?php

namespace Database\Seeders;

use App\Enums\MetodePembayaran;
use App\Enums\ModeBelajar;
use App\Enums\Peran;
use App\Enums\StatusJadwal;
use App\Enums\StatusPembayaran;
use App\Models\AkunPengguna;
use App\Models\JadwalKetersediaan;
use App\Models\KodePromo;
use App\Models\Pesanan;
use App\Models\Siswa;
use App\Models\Tutor;
use App\Services\AlurPesanan;
use App\Services\PemrosesPembayaran;
use App\Services\VerifikasiTutor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Mode QA data on top of the sample data (which already has orders at every
 * step: waiting for the tutor or for payment, paid with upcoming sessions,
 * a session to log, a session waiting for the parent, a disputed session
 * with an open complaint, finished without a review, rejected, cancelled,
 * a refund to process, payouts waiting). This adds what QA also needs:
 *
 * - promo codes that are expired (QAKEDALUWARSA), switched off (QANONAKTIF)
 *   and one use away from their quota (QAHAMPIRHABIS);
 * - a rejected tutor application (Bayu Firmansyah, through VerifikasiTutor);
 * - a paid order the admin cancelled, with its refund waiting.
 *
 * Built through the app's services, dated from today. Runs once: a second
 * run sees QAHAMPIRHABIS and stops.
 */
class DataQaSeeder extends Seeder
{
    public const PENANDA = 'QAHAMPIRHABIS';

    public function __construct(
        private AlurPesanan $alurPesanan,
        private PemrosesPembayaran $pemrosesPembayaran,
        private VerifikasiTutor $verifikasiTutor,
    ) {}

    /**
     * @return bool whether anything was added
     */
    public static function jalankan(): bool
    {
        if (KodePromo::query()->where('kode', self::PENANDA)->exists()) {
            return false;
        }

        app(self::class)->run();

        return true;
    }

    public function run(): void
    {
        $admin = AkunPengguna::query()->where('peran', Peran::Admin)->orderBy('id_akun')->first();

        if ($admin === null || KodePromo::query()->where('kode', self::PENANDA)->exists()) {
            return;
        }

        $hariIni = now()->startOfDay();

        KodePromo::query()->create(['kode' => 'QAKEDALUWARSA', 'persentase' => 10, 'kuota' => 50, 'berlaku_dari' => $hariIni->copy()->subMonths(2)->toDateString(), 'berlaku_sampai' => $hariIni->copy()->subDay()->toDateString(), 'aktif' => true]);
        KodePromo::query()->create(['kode' => 'QANONAKTIF', 'persentase' => 15, 'kuota' => 50, 'berlaku_dari' => $hariIni->copy()->subMonth()->toDateString(), 'berlaku_sampai' => $hariIni->copy()->addYear()->toDateString(), 'aktif' => false]);
        KodePromo::query()->create(['kode' => self::PENANDA, 'persentase' => 20, 'kuota' => 2, 'berlaku_dari' => $hariIni->copy()->subMonth()->toDateString(), 'berlaku_sampai' => $hariIni->copy()->addYear()->toDateString(), 'aktif' => true]);

        // One of QAHAMPIRHABIS's two uses: an order still waiting for the tutor.
        $this->pesan('ratna.sari@edulink.test', self::PENANDA);

        // A paid order the admin cancelled: every session goes back as a refund waiting to be processed.
        $dibatalkan = $this->pesan('priska.damanik@edulink.test');
        if ($dibatalkan !== null) {
            $this->alurPesanan->terima($dibatalkan);
            $pembayaran = $this->pemrosesPembayaran->mulai($dibatalkan, MetodePembayaran::Qris);
            $this->pemrosesPembayaran->terimaNotifikasi($pembayaran->id_pembayaran, $dibatalkan->id_pesanan, StatusPembayaran::Berhasil);
            $this->alurPesanan->batalkanOlehAdmin($dibatalkan, 'Data QA: tutor berhalangan sampai akhir bulan.', $admin);
        }

        // A rejected tutor application.
        $bayu = Tutor::query()->where('kontak', 'bayu.firmansyah@edulink.test')->first();
        if ($bayu !== null && $bayu->status_verifikasi->value === 'menunggu') {
            $this->verifikasiTutor->tolak($bayu, $admin, 'Data QA: kompetensi belum sesuai mata pelajaran yang diajukan.');
        }
    }

    /**
     * An order for the parent's first child with any listed tutor who teaches
     * that level and has a free slot. Null when nothing fits.
     */
    private function pesan(string $kontak, ?string $kode = null): ?Pesanan
    {
        $ortu = AkunPengguna::query()->where('kontak', $kontak)->first();
        $siswa = $ortu ? Siswa::query()->where('id_akun', $ortu->id_akun)->orderBy('id_siswa')->first() : null;

        if ($siswa === null) {
            return null;
        }

        foreach (Tutor::query()->tampil()->with(['profil', 'mataPelajaran', 'jadwal'])->orderBy('id_tutor')->get() as $tutor) {
            $mapel = $tutor->mataPelajaran->firstWhere('jenjang', $siswa->jenjang);
            $jadwal = $tutor->jadwal->firstWhere('status', StatusJadwal::Tersedia);

            if ($mapel === null || $jadwal === null || $tutor->profil?->tarif === null) {
                continue;
            }

            return $this->alurPesanan->buat([
                'siswa' => $siswa,
                'tutor' => $tutor,
                'mapel' => $mapel,
                'id_jadwal' => $jadwal->id_jadwal,
                'mode' => $tutor->profil->offers(ModeBelajar::Online) ? ModeBelajar::Online : ModeBelajar::KunjunganRumah,
                'durasi' => 60,
                'tanggal_mulai' => $this->hariBerikutnya($jadwal),
                'jumlah_pertemuan' => 4,
                'kode_promo' => $kode,
            ], $ortu);
        }

        return null;
    }

    private function hariBerikutnya(JadwalKetersediaan $jadwal): Carbon
    {
        $tanggal = now()->addDay()->startOfDay();

        while ($tanggal->isoWeekday() !== $jadwal->hari->isoWeekday()) {
            $tanggal->addDay();
        }

        return $tanggal;
    }
}
