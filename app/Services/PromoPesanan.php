<?php

namespace App\Services;

use App\Exceptions\PromoDitolak;
use App\Models\AkunPengguna;
use App\Models\KodePromo;
use App\Models\Pesanan;
use App\Support\Format;

/**
 * Promo codes on a parent's first order (CR-001).
 *
 * A code is accepted when it exists, is switched on, today falls within its
 * dates, the account has never had an order paid, the account has no other
 * order using a code, and fewer live orders use the code than its quota.
 * Orders rejected, cancelled or expired before payment do not count for
 * either rule (Pesanan::memakaiPromo).
 *
 * The check runs twice: for the preview, and again with locks inside the
 * transaction that creates the order, so two orders at once cannot both take
 * the last use of the quota or the account's one use.
 */
class PromoPesanan
{
    /**
     * @throws PromoDitolak with the reason to show the parent
     */
    public function periksa(string $kode, AkunPengguna $akun, bool $kunci = false): KodePromo
    {
        $kode = KodePromo::rapikan($kode);

        if ($kunci) {
            // The account first, then the code, always in this order.
            AkunPengguna::query()->whereKey($akun->id_akun)->lockForUpdate()->first();
        }

        $promo = KodePromo::query()->where('kode', $kode)->when($kunci, fn ($query) => $query->lockForUpdate())->first();
        $hariIni = now()->startOfDay();

        if ($promo === null) {
            throw new PromoDitolak("Kode promo \"{$kode}\" tidak dikenal. Periksa lagi penulisannya.");
        }

        if (! $promo->aktif) {
            throw new PromoDitolak("Kode {$promo->kode} sedang tidak aktif.");
        }

        if ($hariIni->lt($promo->berlaku_dari)) {
            throw new PromoDitolak("Kode {$promo->kode} baru berlaku mulai ".Format::tanggal($promo->berlaku_dari).'.');
        }

        if ($hariIni->gt($promo->berlaku_sampai)) {
            throw new PromoDitolak("Kode {$promo->kode} sudah berakhir pada ".Format::tanggal($promo->berlaku_sampai).'.');
        }

        $milikAkun = Pesanan::query()->milikAkun($akun->id_akun);

        if ((clone $milikAkun)->whereHas('komisi')->exists()) {
            throw new PromoDitolak('Kode hanya untuk pesanan pertama. Akun Anda sudah pernah membayar pesanan les privat.');
        }

        $pesananPromo = (clone $milikAkun)->memakaiPromo()->value('id_pesanan');

        if ($pesananPromo !== null) {
            throw new PromoDitolak("Akun Anda sudah memakai kode promo pada pesanan {$pesananPromo}. Satu akun hanya bisa memakai kode promo satu kali.");
        }

        if ($promo->kuota !== null && $promo->jumlahTerpakai() >= $promo->kuota) {
            throw new PromoDitolak("Kode {$promo->kode} sudah habis kuotanya.");
        }

        return $promo;
    }

    /**
     * The discount on a gross total, rounded half up to whole sen like total_biaya.
     */
    public static function potongan(string $total, KodePromo $promo): string
    {
        $potongan = bcadd(bcdiv(bcmul($total, (string) $promo->persentase, 4), '100', 4), '0.005', 2);

        return bccomp($potongan, $total, 2) === 1 ? bcadd($total, '0', 2) : $potongan;
    }
}
