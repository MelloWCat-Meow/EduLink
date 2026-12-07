<?php

namespace Tests\Feature\Pesanan;

use App\Models\AkunPengguna;
use App\Models\KodePromo;
use App\Models\Pengaturan;
use App\Models\Pesanan;
use App\Models\Tutor;
use App\Services\AlurPesanan;
use App\Services\KonfirmasiSesi;
use App\Services\LaporanRingkasan;
use App\Services\PencairanDana;
use App\Services\SaldoTutor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

/**
 * CR-001: the platform bears the discount. Commission comes from the gross
 * price, the tutor's share does not change, refunds give back what was
 * actually paid, and the admin report shows net commission.
 */
class PromoUangTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    private AkunPengguna $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-20 10:00'));
        $this->admin = AkunPengguna::factory()->admin()->create();
        KodePromo::factory()->create(['kode' => 'BIMBEL10', 'persentase' => 10, 'kuota' => null]);
    }

    /**
     * Rp75.000/jam x 1 jam x 4 = Rp300.000 gross, Rp30.000 off, Rp270.000 paid.
     */
    private function pesananPromo(?Tutor $tutor = null, array $ubah = []): Pesanan
    {
        return $this->pesananDibayar(tutor: $tutor, ubah: ['kode_promo' => 'BIMBEL10', ...$ubah])->load('komisi');
    }

    public function test_commission_is_taken_from_the_gross_price_and_the_tutor_share_does_not_change(): void
    {
        $tutor = Tutor::factory()->siapDipesan()->create();
        $pembanding = Tutor::factory()->siapDipesan()->create();

        $promo = $this->pesananPromo($tutor);
        $biasa = $this->pesananDibayar(tutor: $pembanding)->load('komisi');

        $this->assertSame('270000.00', $promo->pembayaran()->sole()->jumlah);
        $this->assertSame('300000.00', $biasa->pembayaran()->sole()->jumlah);

        // 15% of Rp300.000 on both orders.
        $this->assertSame('45000.00', $promo->komisi->nominal);
        $this->assertSame($biasa->komisi->nominal, $promo->komisi->nominal);

        $this->catatDanKonfirmasi($promo);
        $this->catatDanKonfirmasi($biasa);

        $saldo = app(SaldoTutor::class);
        $this->assertSame('255000.00', $saldo->satu($tutor->id_tutor)['saldo']);
        $this->assertSame($saldo->satu($pembanding->id_tutor), $saldo->satu($tutor->id_tutor));

        // The whole share can be paid out.
        $tutor->forceFill(['rekening_bank' => 'BRI', 'rekening_nomor' => '1234567890', 'rekening_atas_nama' => 'Tutor'])->save();
        $pencairan = app(PencairanDana::class)->ajukan($tutor->refresh(), '2026-11', '255000.00');
        app(PencairanDana::class)->setujui($pencairan);
        $this->assertSame('0.00', $saldo->satu($tutor->id_tutor)['saldo']);
    }

    public function test_refunds_give_back_the_amount_paid_per_session_and_never_more_than_the_payment(): void
    {
        $tutor = Tutor::factory()->siapDipesan(['tarif' => '33333.33'])->create();

        // 33.333,33 x 3 = 99.999,99 gross; 10% = 10.000,00 off; 89.999,99 paid.
        $pesanan = $this->pesananPromo($tutor, ['jumlah_pertemuan' => 3]);
        $this->assertSame('99999.99', $pesanan->total_biaya);
        $this->assertSame('10000.00', $pesanan->potongan);
        $this->assertSame('89999.99', $pesanan->pembayaran()->sole()->jumlah);

        // The first session took place; the admin then cancels the order.
        $this->catatDanKonfirmasi($pesanan, 1);
        app(AlurPesanan::class)->batalkanOlehAdmin($pesanan, 'Tutor pindah kota.', $this->admin);

        // Sessions 2 and 3: (33.333 - 3.333) + (33.333,99 - 3.334) = 30.000 + 29.999,99.
        $pengembalian = $pesanan->pengembalian()->sole();
        $this->assertSame('59999.99', $pengembalian->nominal);

        // The first session is then ruled not valid as well: refunded at what was paid for it.
        $sesiPertama = $pesanan->sesi()->orderBy('id_sesi')->first();
        $sesiPertama->forceFill(['status_konfirmasi' => 'menunggu_konfirmasi', 'dikonfirmasi_pada' => null])->save();
        app(KonfirmasiSesi::class)->sanggah($sesiPertama, $pesanan->siswa->wali, 'Tutor tidak datang.');
        app(KonfirmasiSesi::class)->putuskan($sesiPertama->refresh(), $this->admin, false, 'Terbukti tidak hadir.');

        $total = $pesanan->pengembalian()->get()->reduce(fn (string $jumlah, $satu): string => bcadd($jumlah, (string) $satu->nominal, 2), '0.00');
        $this->assertSame('89999.99', $total);
        $this->assertLessThanOrEqual(0, bccomp($total, (string) $pesanan->pembayaran()->sole()->jumlah, 2));

        // The tutor earns nothing from this order, as without a promo.
        $this->assertSame('0.00', app(SaldoTutor::class)->satu($tutor->id_tutor)['saldo']);
    }

    public function test_the_admin_report_shows_the_discount_and_net_commission(): void
    {
        $pesanan = $this->pesananPromo();
        $this->catatDanKonfirmasi($pesanan);

        $laporan = app(LaporanRingkasan::class)->untuk('2026-11');

        $this->assertSame('270000.00', $laporan['total_transaksi']);
        $this->assertSame('30000.00', $laporan['potongan_transaksi']);
        $this->assertSame('45000.00', $laporan['pendapatan_komisi']);
        $this->assertSame('30000.00', $laporan['potongan_promo']);
        $this->assertSame('15000.00', $laporan['pendapatan_komisi_bersih']);

        $this->actingAs($this->admin)->get(route('admin.beranda', ['periode' => '2026-11']))
            ->assertOk()
            ->assertSeeText('Potongan promo')
            ->assertSeeText('Pendapatan komisi bersih')
            ->assertSeeText('Rp15.000');

        $this->actingAs($this->admin)->get(route('admin.laporan.cetak', ['periode' => '2026-11']))
            ->assertOk()
            ->assertSeeText('Pendapatan komisi bersih');

        $csv = $this->actingAs($this->admin)->get(route('admin.laporan.csv', ['periode' => '2026-11']))->getContent();
        $this->assertStringContainsString(";BIMBEL10;30000;270000\r\n", $csv);
        $this->assertMatchesRegularExpression('/\r\nJumlah;4;;;;;45000;30000;15000\r\n/', $csv);
    }

    public function test_net_commission_can_be_negative_and_is_shown_as_such(): void
    {
        Pengaturan::simpan(Pengaturan::KOMISI_PERSEN, '5');

        $pesanan = $this->pesananPromo();
        $this->catatDanKonfirmasi($pesanan);

        $laporan = app(LaporanRingkasan::class)->untuk('2026-11');
        $this->assertSame('15000.00', $laporan['pendapatan_komisi']);
        $this->assertSame('-15000.00', $laporan['pendapatan_komisi_bersih']);

        $this->actingAs($this->admin)->get(route('admin.beranda', ['periode' => '2026-11']))->assertSeeText('−Rp15.000');

        $csv = $this->actingAs($this->admin)->get(route('admin.laporan.csv', ['periode' => '2026-11']))->getContent();
        $this->assertMatchesRegularExpression('/\r\nJumlah;4;;;;;15000;30000;-15000\r\n/', $csv);
    }

    public function test_refunded_sessions_are_not_counted_as_a_platform_discount(): void
    {
        $pesanan = $this->pesananPromo();
        $this->catatDanKonfirmasi($pesanan, 1);
        app(AlurPesanan::class)->batalkanOlehAdmin($pesanan, 'Uji.', $this->admin);

        $laporan = app(LaporanRingkasan::class)->untuk('2026-11');

        // One session held: Rp11.250 commission, Rp7.500 of the discount.
        $this->assertSame('11250.00', $laporan['pendapatan_komisi']);
        $this->assertSame('7500.00', $laporan['potongan_promo']);
        $this->assertSame('3750.00', $laporan['pendapatan_komisi_bersih']);
        // Three sessions back to the parent at Rp67.500 each.
        $this->assertSame('202500.00', $laporan['total_pengembalian']);
    }
}
