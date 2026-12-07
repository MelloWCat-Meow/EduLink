<?php

namespace App\Services;

use App\Enums\StatusKeluhan;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Models\Keluhan;
use App\Models\Pembayaran;
use App\Models\PengembalianDana;
use App\Models\Pesanan;
use App\Models\Tutor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Admin summary for one calendar month (YYYY-MM, Asia/Jakarta), computed
 * straight from the database:
 *
 * - orders per status and per day: orders created in the month;
 * - successful transactions: payments confirmed in the month, at the amount
 *   actually paid (after any promo discount);
 * - commission income: commission per session, in the month the session was
 *   confirmed, from the gross price; the promo discount the platform bears is
 *   recognised the same way (per confirmed session), and net commission is
 *   commission minus that discount. It may be small or negative;
 * - busiest tutors: orders created in the month that were not rejected or cancelled;
 * - tutors awaiting verification and open complaints: the current queue.
 */
class LaporanRingkasan
{
    /**
     * @return array{
     *     periode: string,
     *     jumlah_per_status: array<string, int>,
     *     jumlah_pesanan: int,
     *     total_transaksi: string,
     *     jumlah_transaksi: int,
     *     pendapatan_komisi: string,
     *     potongan_promo: string,
     *     pendapatan_komisi_bersih: string,
     *     potongan_transaksi: string,
     *     tutor_menunggu_verifikasi: int,
     *     keluhan_terbuka: int,
     *     tutor_terlaris: Collection<int, Tutor>,
     *     pesanan_per_hari: array<int, int>
     * }
     */
    public function untuk(string $periode): array
    {
        $mulai = Carbon::createFromFormat('!Y-m', $periode)->startOfMonth();
        $akhir = $mulai->copy()->endOfMonth();
        $rentang = [$mulai, $akhir];

        $perStatus = Pesanan::query()->whereBetween('created_at', $rentang)
            ->groupBy('status')->selectRaw('status, COUNT(*) as jumlah')->pluck('jumlah', 'status');

        $jumlahPerStatus = [];
        foreach (StatusPesanan::cases() as $status) {
            $jumlahPerStatus[$status->value] = (int) ($perStatus[$status->value] ?? 0);
        }

        $transaksi = Pembayaran::query()
            ->where('status', StatusPembayaran::Berhasil)
            ->whereBetween('diproses_pada', $rentang)
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(jumlah), 0) as total')
            ->first();

        // Discounts on the payments of the month (an order has at most one successful payment).
        $potonganTransaksi = Pesanan::query()
            ->whereIn('id_pesanan', Pembayaran::query()->select('id_pesanan')->where('status', StatusPembayaran::Berhasil)->whereBetween('diproses_pada', $rentang))
            ->sum('potongan');

        // Commission is recognised per session, in the month that session was
        // confirmed (by the parent, automatically, or by the admin's ruling).
        // "Ditahan" is the commission of sessions not settled yet, right now.
        [$komisi, $komisiDitahan, $potongan] = $this->komisi($rentang);

        // Refunds by the month the admin cancelled the order (when the debt arose).
        $pengembalian = PengembalianDana::query()->whereBetween('created_at', $rentang)
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(nominal), 0) as total')
            ->first();

        $pesananNyata = fn ($pesanan) => $pesanan
            ->whereBetween('created_at', $rentang)
            ->whereNotIn('status', [StatusPesanan::Ditolak, StatusPesanan::Batal]);

        $tanggalPesanan = Pesanan::query()->whereBetween('created_at', $rentang)->pluck('created_at');
        $perHari = array_fill(1, $mulai->daysInMonth, 0);
        foreach ($tanggalPesanan as $waktu) {
            $perHari[Carbon::parse($waktu)->day]++;
        }

        return [
            'periode' => $periode,
            'jumlah_per_status' => $jumlahPerStatus,
            'jumlah_pesanan' => array_sum($jumlahPerStatus),
            'total_transaksi' => bcadd((string) $transaksi->total, '0', 2),
            'jumlah_transaksi' => (int) $transaksi->jumlah,
            'pendapatan_komisi' => $komisi,
            'potongan_promo' => $potongan,
            'pendapatan_komisi_bersih' => bcsub($komisi, $potongan, 2),
            'potongan_transaksi' => bcadd((string) $potonganTransaksi, '0', 2),
            'komisi_ditahan' => $komisiDitahan,
            'total_pengembalian' => bcadd((string) $pengembalian->total, '0', 2),
            'jumlah_pengembalian' => (int) $pengembalian->jumlah,
            'tutor_menunggu_verifikasi' => Tutor::query()->menungguVerifikasi()->count(),
            'keluhan_terbuka' => Keluhan::query()->whereIn('status', [StatusKeluhan::Baru, StatusKeluhan::Diproses])->count(),
            'tutor_terlaris' => Tutor::query()
                ->withCount(['pesanan as jumlah_pesanan' => $pesananNyata])
                ->whereHas('pesanan', $pesananNyata)
                ->orderByDesc('jumlah_pesanan')
                ->orderBy('nama')
                ->limit(5)
                ->get(),
            'pesanan_per_hari' => $perHari,
        ];
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}  $rentang
     *                                                A confirmed session brings its commission and costs its share of the
     *                                                promo discount. A refunded or not-valid session does neither: the
     *                                                parent gets back what they paid for it and the tutor gets nothing.
     * @return array{0: string, 1: string, 2: string} commission recognised in the period, commission held now, discount recognised in the period
     */
    private function komisi(array $rentang): array
    {
        $diakui = '0.00';
        $ditahan = '0.00';
        $potongan = '0.00';

        $pesanan = Pesanan::query()->whereHas('komisi')->with(['komisi', 'sesi'])->get();

        foreach ($pesanan as $satu) {
            foreach (SaldoTutor::porsiSesi($satu) as $porsi) {
                $dikonfirmasiPada = $porsi['sesi']->dikonfirmasi_pada;

                if ($porsi['keadaan'] === 'tersedia' && $dikonfirmasiPada !== null && $dikonfirmasiPada->between($rentang[0], $rentang[1])) {
                    $diakui = bcadd($diakui, $porsi['komisi'], 2);
                    $potongan = bcadd($potongan, $porsi['potongan'], 2);
                } elseif ($porsi['keadaan'] === 'ditahan') {
                    $ditahan = bcadd($ditahan, $porsi['komisi'], 2);
                }
            }
        }

        return [$diakui, $ditahan, $potongan];
    }
}
