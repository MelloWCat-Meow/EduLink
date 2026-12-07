<?php

use App\Enums\StatusPembayaran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * CR-001: v_laporan_transaksi_harian gains total_potongan, the promo
     * discounts the platform bore on the day's payments. total_pembayaran
     * already sums pembayaran.jumlah, the amount actually paid, and
     * total_komisi stays the gross commission, so platform income for the day
     * is total_komisi - total_potongan. The other two views are unaffected.
     */
    public function up(): void
    {
        $this->buat(true);
    }

    public function down(): void
    {
        $this->buat(false);
    }

    private function buat(bool $denganPotongan): void
    {
        $berhasil = DB::getPdo()->quote(StatusPembayaran::Berhasil->value);
        $potongan = $denganPotongan ? ",\n                   COALESCE(SUM(p.potongan), 0) AS total_potongan" : '';
        $gabung = $denganPotongan ? 'JOIN pesanan p ON p.id_pesanan = b.id_pesanan' : '';

        DB::statement('DROP VIEW IF EXISTS v_laporan_transaksi_harian');
        DB::statement("CREATE VIEW v_laporan_transaksi_harian AS
            SELECT DATE(b.diproses_pada) AS tanggal,
                   COUNT(*) AS jumlah_pembayaran,
                   SUM(b.jumlah) AS total_pembayaran,
                   COALESCE(SUM(k.nominal), 0) AS total_komisi{$potongan}
            FROM pembayaran b
            {$gabung}
            LEFT JOIN komisi_biaya_layanan k ON k.id_pesanan = b.id_pesanan
            WHERE b.status = {$berhasil} AND b.diproses_pada IS NOT NULL
            GROUP BY DATE(b.diproses_pada)");
    }
};
