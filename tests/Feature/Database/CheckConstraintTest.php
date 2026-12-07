<?php

namespace Tests\Feature\Database;

use App\Models\KodePromo;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

/**
 * The CHECK constraints exist on MySQL/MariaDB only (SQLite cannot add them to
 * an existing table), so this runs against a MySQL connection, e.g.
 * DB_CONNECTION=mysql DB_DATABASE=edulink_test php artisan test --filter=CheckConstraintTest
 */
class CheckConstraintTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    protected bool $dropViews = true;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('CHECK constraint hanya dipasang di MySQL/MariaDB.');
        }
    }

    public function test_rating_above_five_is_rejected(): void
    {
        $pesanan = $this->pesananSelesai();

        $this->expectException(QueryException::class);

        $pesanan->ulasan()->create(['nilai' => 6]);
    }

    public function test_unknown_order_status_is_rejected(): void
    {
        $pesanan = $this->pesananBaru();

        $this->expectException(QueryException::class);

        DB::table('pesanan')->where('id_pesanan', $pesanan->id_pesanan)->update(['status' => 'asal']);
    }

    public function test_zero_payment_amount_is_rejected(): void
    {
        $pembayaran = $this->pesananDibayar()->pembayaran()->firstOrFail();

        $this->expectException(QueryException::class);

        DB::table('pembayaran')->where('id_pembayaran', $pembayaran->id_pembayaran)->update(['jumlah' => 0]);
    }

    public function test_commission_above_one_hundred_percent_is_rejected(): void
    {
        $komisi = $this->pesananDibayar()->komisi()->firstOrFail();

        $this->expectException(QueryException::class);

        DB::table('komisi_biaya_layanan')->where('id_komisi', $komisi->id_komisi)->update(['persentase' => 150]);
    }

    public function test_promo_percentage_outside_1_to_100_is_rejected(): void
    {
        $promo = KodePromo::factory()->create();

        foreach ([0, 101] as $persen) {
            try {
                DB::table('kode_promo')->where('id_promo', $promo->id_promo)->update(['persentase' => $persen]);
                $this->fail("Persentase {$persen} should be rejected.");
            } catch (QueryException) {
                $this->assertSame('10.00', $promo->refresh()->persentase);
            }
        }
    }

    public function test_promo_end_before_start_is_rejected(): void
    {
        $promo = KodePromo::factory()->create(['berlaku_dari' => '2026-11-01']);

        $this->expectException(QueryException::class);

        DB::table('kode_promo')->where('id_promo', $promo->id_promo)->update(['berlaku_sampai' => '2026-10-31']);
    }

    public function test_negative_discount_is_rejected(): void
    {
        $pesanan = $this->pesananBaru();

        $this->expectException(QueryException::class);

        DB::table('pesanan')->where('id_pesanan', $pesanan->id_pesanan)->update(['potongan' => -1]);
    }

    public function test_discount_above_the_order_total_is_rejected(): void
    {
        $pesanan = $this->pesananBaru();

        $this->expectException(QueryException::class);

        DB::table('pesanan')->where('id_pesanan', $pesanan->id_pesanan)->update(['potongan' => DB::raw('total_biaya + 1')]);
    }

    public function test_valid_promo_rows_still_pass(): void
    {
        KodePromo::factory()->create(['kode' => 'PENUH', 'persentase' => 100, 'kuota' => 0]);
        KodePromo::factory()->create(['kode' => 'BIMBEL10', 'kuota' => null]);
        $pesanan = $this->pesananBaru(ubah: ['kode_promo' => 'BIMBEL10']);

        DB::table('pesanan')->where('id_pesanan', $pesanan->id_pesanan)->update(['potongan' => DB::raw('total_biaya')]);

        $this->assertSame($pesanan->total_biaya, $pesanan->refresh()->potongan);
    }

    public function test_valid_rows_still_pass(): void
    {
        $pesanan = $this->pesananSelesai();
        $pesanan->ulasan()->create(['nilai' => 5]);

        DB::table('komisi_biaya_layanan')->where('id_pesanan', $pesanan->id_pesanan)->update(['persentase' => 0, 'nominal' => 0]);

        $this->assertDatabaseHas('rating_ulasan', ['id_pesanan' => $pesanan->id_pesanan, 'nilai' => 5]);
    }
}
