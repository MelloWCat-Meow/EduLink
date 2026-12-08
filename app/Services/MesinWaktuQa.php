<?php

namespace App\Services;

use App\Enums\StatusJadwalUlang;
use App\Enums\StatusKonfirmasiSesi;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Exceptions\AksiDitolak;
use App\Models\Pembayaran;
use App\Models\PermintaanJadwalUlang;
use App\Models\Pesanan;
use App\Models\SesiPembelajaran;
use App\Support\Format;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Mode QA's time machine. Each action only moves a time column (session
 * time, when a session was logged, a hold deadline, a reschedule's old time)
 * into the past, notes it on the order timeline, and then lets the existing
 * services make every status change with their own rules: AlurPesanan,
 * KonfirmasiSesi, JadwalUlang and PemrosesPembayaran. Nothing here sets a
 * status itself. Only reachable through PastikanModeQa.
 */
class MesinWaktuQa
{
    /**
     * The scheduled jobs from routes/console.php, in the order they run.
     */
    public const TUGAS = [
        'edulink:lepas-penahanan',
        'edulink:jadwal-ulang-kedaluwarsa',
        'edulink:konfirmasi-otomatis',
        'edulink:pengingat-sesi',
    ];

    public function __construct(
        private AlurPesanan $alurPesanan,
        private KonfirmasiSesi $konfirmasiSesi,
        private JadwalUlang $jadwalUlang,
        private PemrosesPembayaran $pemrosesPembayaran,
    ) {}

    /**
     * Moves one session that is not logged yet to five minutes ago, so the
     * tutor may log it (AlurPesanan::catatKehadiran only accepts started sessions).
     */
    public function majukanSesi(SesiPembelajaran $sesi): void
    {
        $this->pastikanBisaDimajukan($sesi);

        DB::transaction(function () use ($sesi): void {
            $lama = $sesi->waktu;
            $sesi->forceFill(['waktu' => now()->subMinutes(5)->startOfMinute()])->save();

            $this->catat($sesi->pesanan()->firstOrFail(), "Waktu sesi {$sesi->id_sesi} dimajukan dari ".Format::waktu($lama).' ke '.Format::waktu($sesi->waktu).'.');
        });
    }

    /**
     * Moves every session not logged yet into the last minutes, keeping their order.
     *
     * @return int the number of sessions moved
     */
    public function majukanSemuaSesi(Pesanan $pesanan): int
    {
        if ($pesanan->status !== StatusPesanan::Dibayar) {
            throw new AksiDitolak('Sesi hanya bisa dimajukan pada pesanan yang sudah dibayar.');
        }

        $sesi = $pesanan->sesi()->whereNull('kehadiran')->whereNull('id_pengembalian')->orderBy('waktu')->get();

        if ($sesi->isEmpty()) {
            throw new AksiDitolak('Tidak ada sesi yang belum dicatat.');
        }

        DB::transaction(function () use ($pesanan, $sesi): void {
            $mulai = now()->startOfMinute()->subMinutes(5 * $sesi->count());

            foreach ($sesi->values() as $urutan => $satu) {
                $satu->forceFill(['waktu' => $mulai->copy()->addMinutes(5 * $urutan)])->save();
            }

            $this->catat($pesanan, "{$sesi->count()} sesi yang belum dicatat dimajukan ke beberapa menit lalu.");
        });

        return $sesi->count();
    }

    /**
     * Treats a logged session as logged more than 48 hours ago, then runs
     * the automatic confirmation.
     *
     * @return int sessions confirmed automatically
     */
    public function lewatkanBatasKonfirmasi(SesiPembelajaran $sesi): int
    {
        if ($sesi->status_konfirmasi !== StatusKonfirmasiSesi::MenungguKonfirmasi) {
            throw new AksiDitolak('Hanya sesi yang menunggu konfirmasi orang tua yang bisa dilewatkan 48 jamnya.');
        }

        DB::transaction(function () use ($sesi): void {
            $sesi->forceFill(['dicatat_pada' => now()->subHours(KonfirmasiSesi::BATAS_JAM)->subMinute()])->save();

            $this->catat($sesi->pesanan()->firstOrFail(), "Sesi {$sesi->id_sesi} dianggap dicatat lebih dari ".KonfirmasiSesi::BATAS_JAM.' jam lalu.');
        });

        return $this->konfirmasiSesi->konfirmasiOtomatis();
    }

    /**
     * Moves the 24-hour deadline (tutor's answer or payment) into the past,
     * then lets AlurPesanan cancel the order and free the slot.
     */
    public function lewatkanBatasTahan(Pesanan $pesanan): bool
    {
        if (! $pesanan->status->holdsSlot() || $pesanan->ditahan_hingga === null) {
            throw new AksiDitolak('Batas 24 jam hanya ada pada pesanan yang menunggu tutor atau menunggu pembayaran.');
        }

        DB::transaction(function () use ($pesanan): void {
            $this->geserBatasTahan($pesanan);
        });

        return $this->alurPesanan->kedaluwarsakan($pesanan);
    }

    /**
     * Moves an unanswered reschedule request's old time (and so the session,
     * which stays there until the request is answered) into the past, then
     * lets JadwalUlang expire it.
     *
     * @return int requests expired
     */
    public function lewatkanBatasJadwalUlang(PermintaanJadwalUlang $permintaan): int
    {
        if ($permintaan->status !== StatusJadwalUlang::Menunggu) {
            throw new AksiDitolak('Pengajuan jadwal ulang ini sudah dijawab.');
        }

        DB::transaction(function () use ($permintaan): void {
            $waktu = now()->subMinute()->startOfMinute();
            $sesi = $permintaan->sesi()->firstOrFail();

            $permintaan->forceFill(['waktu_lama' => $waktu])->save();
            $sesi->forceFill(['waktu' => $waktu])->save();

            $this->catat($sesi->pesanan()->firstOrFail(), "Batas jadwal ulang sesi {$sesi->id_sesi} dilewatkan: waktu sesi semula dimajukan ke ".Format::waktu($waktu).'.');
        });

        return $this->jadwalUlang->kedaluwarsakan();
    }

    /**
     * A payment that arrives after the deadline: the deadline is moved into
     * the past, then the success is handed to PemrosesPembayaran, which
     * refuses it and cancels the order as it would for a late gateway call.
     */
    public function bayarTerlambat(Pembayaran $pembayaran): Pembayaran
    {
        if ($pembayaran->status !== StatusPembayaran::Pending) {
            throw new AksiDitolak('Pembayaran ini sudah diproses.');
        }

        $pesanan = $pembayaran->pesanan()->firstOrFail();

        if ($pesanan->status !== StatusPesanan::MenungguPembayaran) {
            throw new AksiDitolak('Pesanan ini sudah tidak menunggu pembayaran.');
        }

        DB::transaction(function () use ($pesanan): void {
            $this->geserBatasTahan($pesanan);
        });

        return $this->pemrosesPembayaran->terimaNotifikasi($pembayaran->id_pembayaran, $pesanan->id_pesanan, StatusPembayaran::Berhasil);
    }

    /**
     * Runs the scheduled jobs now and returns what each reported.
     *
     * @return array<string, string> command => its output
     */
    public function jalankanTugas(): array
    {
        $hasil = [];

        foreach (self::TUGAS as $perintah) {
            Artisan::call($perintah);
            $hasil[$perintah] = trim(preg_replace('/\s+/', ' ', strip_tags(Artisan::output())) ?? '');
        }

        return $hasil;
    }

    private function pastikanBisaDimajukan(SesiPembelajaran $sesi): void
    {
        if ($sesi->kehadiran !== null || $sesi->id_pengembalian !== null) {
            throw new AksiDitolak('Sesi ini sudah dicatat atau dikembalikan.');
        }

        if ($sesi->pesanan()->firstOrFail()->status !== StatusPesanan::Dibayar) {
            throw new AksiDitolak('Sesi hanya bisa dimajukan pada pesanan yang sudah dibayar.');
        }
    }

    private function geserBatasTahan(Pesanan $pesanan): void
    {
        $lama = $pesanan->ditahan_hingga;
        $pesanan->forceFill(['ditahan_hingga' => now()->subMinute()])->save();

        $this->catat($pesanan, 'Batas waktu '.($pesanan->status === StatusPesanan::MenungguKonfirmasiTutor ? 'tutor menjawab' : 'pembayaran').' '.Format::waktu($lama).' dilewatkan.');
    }

    /**
     * A timeline entry for the time change. The order's status is unchanged.
     */
    private function catat(Pesanan $pesanan, string $catatan): void
    {
        $pesanan->riwayat()->create([
            'status' => $pesanan->status,
            'catatan' => '[Alat QA] '.$catatan,
            'id_akun' => auth()->id(),
            'dicatat_pada' => now(),
        ]);
    }
}
