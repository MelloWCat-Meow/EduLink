<?php

namespace Tests\Feature\Ortu;

use App\Enums\MetodePembayaran;
use App\Enums\ModeBelajar;
use App\Enums\StatusPesanan;
use App\Exceptions\PromoDitolak;
use App\Models\AkunPengguna;
use App\Models\KodePromo;
use App\Models\MataPelajaran;
use App\Models\Pesanan;
use App\Models\Siswa;
use App\Models\Tutor;
use App\Services\AlurPesanan;
use App\Services\PemrosesPembayaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

/**
 * CR-001: a promo code on the parent's first order, from the booking form to the payment.
 */
class KodePromoTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    private Tutor $tutor;

    private AkunPengguna $ortu;

    private Siswa $siswa;

    private KodePromo $promo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-20 10:00'));

        $mapel = MataPelajaran::factory()->create(['kode_mapel' => 'MTK-SMP', 'nama' => 'Matematika', 'jenjang' => 'SMP']);
        $this->tutor = Tutor::factory()->siapDipesan(['tarif' => '80000.00', 'melayani_kunjungan' => false])->create();
        $this->tutor->mataPelajaran()->sync([$mapel->kode_mapel]);
        $this->tutor->jadwal()->update(['hari' => 'senin', 'jam' => '16:00:00']);
        foreach (['17:00:00', '18:00:00', '19:00:00'] as $jam) {
            $this->tutor->jadwal()->create(['hari' => 'senin', 'jam' => $jam, 'status' => 'tersedia']);
        }

        [$this->ortu, $this->siswa] = $this->ortuBaru();

        $this->promo = KodePromo::factory()->create(['kode' => 'BIMBEL10', 'persentase' => 10, 'kuota' => 50, 'berlaku_dari' => '2026-11-01', 'berlaku_sampai' => '2027-12-31']);
    }

    /**
     * @return array{0: AkunPengguna, 1: Siswa}
     */
    private function ortuBaru(): array
    {
        $ortu = AkunPengguna::factory()->ortu()->create();

        return [$ortu, Siswa::factory()->for($ortu, 'wali')->create(['jenjang' => 'SMP'])];
    }

    /**
     * 80.000/jam x 1,5 jam x 4 = Rp480.000 gross.
     *
     * @return array<string, mixed>
     */
    private function isian(array $ubah = [], ?Siswa $siswa = null, int $slot = 0): array
    {
        return [
            'id_siswa' => ($siswa ?? $this->siswa)->id_siswa,
            'kode_mapel' => 'MTK-SMP',
            'id_jadwal' => $this->tutor->jadwal()->orderBy('jam')->pluck('id_jadwal')[$slot],
            'mode' => 'online',
            'durasi' => 90,
            'tanggal_mulai' => '2026-11-23',
            'jumlah_pertemuan' => 4,
            'kode_promo' => 'BIMBEL10',
            ...$ubah,
        ];
    }

    private function pesan(array $ubah = [], ?AkunPengguna $ortu = null, ?Siswa $siswa = null, int $slot = 0): Pesanan
    {
        $this->actingAs($ortu ?? $this->ortu)
            ->post(route('tutor.pesan.store', $this->tutor), $this->isian(['konfirmasi' => 1, ...$ubah], $siswa, $slot))
            ->assertSessionHasNoErrors();

        return Pesanan::query()->latest('id_pesanan')->firstOrFail();
    }

    public function test_preview_shows_normal_price_discount_and_total_to_pay(): void
    {
        $this->actingAs($this->ortu)->post(route('tutor.pesan.store', $this->tutor), $this->isian(['kode_promo' => ' bimbel 10 ']))
            ->assertOk()
            ->assertSeeText('Harga normal')
            ->assertSeeText('Rp480.000')
            ->assertSeeText('Potongan promo BIMBEL10 (10%)')
            ->assertSeeText('−Rp48.000')
            ->assertSeeText('Total yang harus dibayar')
            ->assertSeeText('Rp432.000');

        $this->assertDatabaseCount('pesanan', 0);
    }

    public function test_a_valid_code_fixes_the_discount_on_the_order_and_the_payment_bills_the_net_amount(): void
    {
        $pesanan = $this->pesan();

        $this->assertSame('480000.00', $pesanan->total_biaya);
        $this->assertSame('48000.00', $pesanan->potongan);
        $this->assertSame($this->promo->id_promo, $pesanan->id_promo);
        $this->assertSame('432000.00', $pesanan->totalDibayar());

        app(AlurPesanan::class)->terima($pesanan);
        $this->actingAs($this->ortu)->get(route('pesanan.show', $pesanan))
            ->assertSeeText('Potongan promo BIMBEL10')
            ->assertSeeText('Bayar Rp432.000');

        $this->actingAs($this->ortu)->post(route('pesanan.bayar', $pesanan), ['metode' => 'qris']);
        $pembayaran = $pesanan->pembayaran()->sole();
        $this->assertSame('432000.00', $pembayaran->jumlah);

        $this->actingAs($this->ortu)->get(route('pembayaran.konfirmasi', $pembayaran))
            ->assertOk()
            ->assertSeeText('Harga normal')
            ->assertSeeText('−Rp48.000')
            ->assertSeeText('Rp432.000');

        $this->actingAs($this->ortu)->post(route('pembayaran.konfirmasi.store', $pembayaran), ['hasil' => 'berhasil']);
        $this->assertSame(StatusPesanan::Dibayar, $pesanan->refresh()->status);

        $this->actingAs($this->ortu)->get(route('pembayaran.index'))
            ->assertSeeText('Rp480.000')
            ->assertSeeText('−Rp48.000')
            ->assertSeeText('Rp432.000');
    }

    public function test_the_discount_is_rounded_half_up_to_whole_sen_like_the_total(): void
    {
        $this->promo->update(['persentase' => '12.5']);
        $this->tutor->profil->update(['tarif' => '33333.33']);

        // 33.333,33 x 1 jam x 1 = 33.333,33; 12,5% = 4.166,66625 -> 4.166,67.
        $pesanan = $this->pesan(['durasi' => 60, 'jumlah_pertemuan' => 1]);

        $this->assertSame('33333.33', $pesanan->total_biaya);
        $this->assertSame('4166.67', $pesanan->potongan);
        $this->assertSame('29166.66', $pesanan->totalDibayar());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function kodeDitolak(): array
    {
        return [
            'tidak dikenal' => [['kode_promo' => 'BIMBEL99'], 'Kode promo "BIMBEL99" tidak dikenal. Periksa lagi penulisannya.'],
            'nonaktif' => [['aktif' => false], 'Kode BIMBEL10 sedang tidak aktif.'],
            'belum berlaku' => [['berlaku_dari' => '2026-12-01'], 'Kode BIMBEL10 baru berlaku mulai 1 Desember 2026.'],
            'kedaluwarsa' => [['berlaku_sampai' => '2026-11-19'], 'Kode BIMBEL10 sudah berakhir pada 19 November 2026.'],
        ];
    }

    #[DataProvider('kodeDitolak')]
    public function test_unusable_codes_get_a_specific_message(array $ubah, string $pesan): void
    {
        $kode = $ubah['kode_promo'] ?? null;
        unset($ubah['kode_promo']);
        $this->promo->update($ubah);

        $this->actingAs($this->ortu)->post(route('tutor.pesan.store', $this->tutor), $this->isian($kode ? ['kode_promo' => $kode] : []))
            ->assertSessionHasErrors(['kode_promo' => $pesan]);

        $this->assertDatabaseCount('pesanan', 0);
    }

    public function test_the_code_is_only_for_a_first_order(): void
    {
        $this->pesananDibayar(siswa: $this->siswa);

        $this->actingAs($this->ortu)->post(route('tutor.pesan.store', $this->tutor), $this->isian())
            ->assertSessionHasErrors(['kode_promo' => 'Kode hanya untuk pesanan pertama. Akun Anda sudah pernah membayar pesanan les privat.']);
    }

    public function test_an_order_paid_and_then_cancelled_still_counts_as_a_past_order(): void
    {
        $dibayar = $this->pesananDibayar(siswa: $this->siswa);
        app(AlurPesanan::class)->batalkanOlehAdmin($dibayar, 'Uji.', AkunPengguna::factory()->admin()->create());

        $this->actingAs($this->ortu)->post(route('tutor.pesan.store', $this->tutor), $this->isian())
            ->assertSessionHasErrors(['kode_promo' => 'Kode hanya untuk pesanan pertama. Akun Anda sudah pernah membayar pesanan les privat.']);
    }

    public function test_one_account_uses_a_code_only_once(): void
    {
        $pertama = $this->pesan();

        $this->actingAs($this->ortu)->post(route('tutor.pesan.store', $this->tutor), $this->isian([], slot: 1))
            ->assertSessionHasErrors(['kode_promo' => "Akun Anda sudah memakai kode promo pada pesanan {$pertama->id_pesanan}. Satu akun hanya bisa memakai kode promo satu kali."]);

        // Another code does not get around it either.
        KodePromo::factory()->create(['kode' => 'RAPOR15', 'persentase' => 15]);
        $this->actingAs($this->ortu)->post(route('tutor.pesan.store', $this->tutor), $this->isian(['kode_promo' => 'RAPOR15'], slot: 1))
            ->assertSessionHasErrors('kode_promo');
    }

    public function test_an_order_without_a_code_does_not_use_up_the_right(): void
    {
        $tanpaKode = $this->pesan(['kode_promo' => '']);

        $this->assertNull($tanpaKode->id_promo);
        $this->assertSame('0.00', $tanpaKode->potongan);

        $denganKode = $this->pesan(slot: 1);
        $this->assertSame('48000.00', $denganKode->potongan);
    }

    public function test_the_quota_runs_out(): void
    {
        $this->promo->update(['kuota' => 1]);
        $this->pesan();

        [$lain, $anakLain] = $this->ortuBaru();
        $this->actingAs($lain)->post(route('tutor.pesan.store', $this->tutor), $this->isian([], $anakLain, slot: 1))
            ->assertSessionHasErrors(['kode_promo' => 'Kode BIMBEL10 sudah habis kuotanya.']);
    }

    public function test_orders_cancelled_rejected_or_expired_before_payment_give_back_the_quota_and_the_right(): void
    {
        $this->promo->update(['kuota' => 1]);
        $alur = app(AlurPesanan::class);

        $batal = $this->pesan();
        $alur->batalkanOlehOrtu($batal, $this->ortu);
        $this->assertSame(0, $this->promo->jumlahTerpakai());

        $ditolak = $this->pesan(slot: 1);
        $alur->tolak($ditolak, 'Penuh.');

        $kedaluwarsa = $this->pesan(slot: 2);
        $this->travel(AlurPesanan::MASA_TAHAN_JAM + 1)->hours();
        $alur->lepasPenahananKedaluwarsa();
        $this->assertSame(StatusPesanan::Batal, $kedaluwarsa->refresh()->status);
        $this->assertSame(0, $this->promo->jumlahTerpakai());

        // The same parent, and the last use of the quota, are still available.
        $this->travelBack();
        $this->travelTo(Carbon::parse('2026-11-20 10:00'));
        $lagi = $this->pesan(slot: 3);
        $this->assertSame('48000.00', $lagi->potongan);
        $this->assertSame(1, $this->promo->jumlahTerpakai());
    }

    public function test_two_orders_racing_for_the_last_use_get_only_one_discount(): void
    {
        $this->promo->update(['kuota' => 1]);
        [$lain, $anakLain] = $this->ortuBaru();

        // Both parents see the discount in the preview.
        $this->actingAs($this->ortu)->post(route('tutor.pesan.store', $this->tutor), $this->isian())->assertOk()->assertSeeText('Rp432.000');
        $this->actingAs($lain)->post(route('tutor.pesan.store', $this->tutor), $this->isian([], $anakLain, slot: 1))->assertOk()->assertSeeText('Rp432.000');

        $this->pesan();

        // The second confirmation is checked again inside the locked
        // transaction, whatever the preview said, and nothing is created.
        try {
            app(AlurPesanan::class)->buat($this->pesananData($anakLain, 1), $lain);
            $this->fail('The second order should have been refused.');
        } catch (PromoDitolak $e) {
            $this->assertSame('Kode BIMBEL10 sudah habis kuotanya.', $e->getMessage());
        }

        $this->assertSame(1, Pesanan::query()->count());
        $this->assertSame(1, $this->promo->jumlahTerpakai());
    }

    public function test_changing_or_switching_off_the_code_leaves_existing_orders_alone(): void
    {
        $pesanan = $this->pesan();
        $this->promo->update(['persentase' => 50, 'aktif' => false]);

        app(AlurPesanan::class)->terima($pesanan);
        $pembayaran = app(PemrosesPembayaran::class)->mulai($pesanan, MetodePembayaran::Qris);

        $this->assertSame('48000.00', $pesanan->refresh()->potongan);
        $this->assertSame('432000.00', $pembayaran->jumlah);
    }

    /**
     * @return array<string, mixed>
     */
    private function pesananData(Siswa $siswa, int $slot): array
    {
        return [
            'siswa' => $siswa,
            'tutor' => $this->tutor->load('profil'),
            'mapel' => MataPelajaran::query()->findOrFail('MTK-SMP'),
            'id_jadwal' => $this->tutor->jadwal()->orderBy('jam')->pluck('id_jadwal')[$slot],
            'mode' => ModeBelajar::Online,
            'durasi' => 90,
            'tanggal_mulai' => Carbon::parse('2026-11-23'),
            'jumlah_pertemuan' => 4,
            'kode_promo' => 'BIMBEL10',
        ];
    }
}
