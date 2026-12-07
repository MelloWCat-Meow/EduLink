<?php

namespace App\Support;

use App\Models\Pesanan;
use App\Models\SesiPembelajaran;
use Illuminate\Support\Collection;

/**
 * Splits an order's total, its commission and its promo discount over its
 * sessions.
 *
 *   nilai per sesi    = total_biaya (gross) / jumlah_pertemuan, rounded down to whole rupiah
 *   komisi per sesi   = commission charged at payment / jumlah_pertemuan, same rounding
 *   potongan per sesi = promo discount / jumlah_pertemuan, same rounding
 *   bagian tutor      = nilai - komisi          (the promo never touches it)
 *   dibayar per sesi  = nilai - potongan        (what the parent paid for it, and
 *                                                what a refund gives back)
 *
 * The last session (by creation order, so a reschedule never moves the
 * remainder) takes what rounding left over, so the sessions always add up
 * to exactly the order total, the commission charged, the discount and the
 * amount paid. Refunds therefore never exceed what was paid.
 */
final class PembagianSesi
{
    /**
     * @param  Collection<int, SesiPembelajaran>  $sesi  every session of the order
     * @return array<string, array{nilai: string, komisi: string, bagian: string, potongan: string, dibayar: string}> keyed by id_sesi
     */
    public static function untuk(Pesanan $pesanan, Collection $sesi, string|int|float|null $komisiTotal): array
    {
        $urut = $sesi->sortBy('id_sesi', SORT_NATURAL)->values();
        $jumlah = max(1, $urut->count());

        $bagi = function (string|int|float|null $total) use ($jumlah): array {
            $total = bcadd((string) ($total ?? 0), '0', 2);
            $dasar = bcadd(bcdiv($total, (string) $jumlah, 0), '0', 2);

            return [$dasar, bcsub($total, bcmul($dasar, (string) ($jumlah - 1), 2), 2)];
        };

        [$nilaiDasar, $nilaiAkhir] = $bagi($pesanan->total_biaya);
        [$komisiDasar, $komisiAkhir] = $bagi($komisiTotal);
        [$potonganDasar, $potonganAkhir] = $bagi($pesanan->potongan);

        $hasil = [];

        foreach ($urut as $indeks => $satu) {
            $terakhir = $indeks === $jumlah - 1;
            $nilai = $terakhir ? $nilaiAkhir : $nilaiDasar;
            $komisi = $terakhir ? $komisiAkhir : $komisiDasar;
            $potongan = $terakhir ? $potonganAkhir : $potonganDasar;

            $hasil[$satu->id_sesi] = [
                'nilai' => $nilai,
                'komisi' => $komisi,
                'bagian' => bcsub($nilai, $komisi, 2),
                'potongan' => $potongan,
                'dibayar' => bcsub($nilai, $potongan, 2),
            ];
        }

        return $hasil;
    }
}
