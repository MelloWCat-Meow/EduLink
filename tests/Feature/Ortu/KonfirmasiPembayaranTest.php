<?php

namespace Tests\Feature\Ortu;

use App\Enums\JenisNotifikasi;
use App\Enums\StatusJadwal;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Models\AkunPengguna;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\Siswa;
use App\Models\Tutor;
use App\Notifications\Pemberitahuan;
use App\Support\TandaTanganWebhook;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

/**
 * The simulated checkout, in production: there is no switch that turns it off.
 */
class KonfirmasiPembayaranTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['env'] = 'production';
        // CSRF is enforced outside the testing environment; the forms carry the token.
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function wali(Pesanan $pesanan): AkunPengguna
    {
        return AkunPengguna::query()->findOrFail(Siswa::query()->whereKey($pesanan->id_siswa)->value('id_akun'));
    }

    /**
     * Presses "Bayar" on the order page and returns the pending payment.
     */
    private function mulaiBayar(Pesanan $pesanan): Pembayaran
    {
        $this->actingAs($this->wali($pesanan))
            ->post(route('pesanan.bayar', $pesanan), ['metode' => 'virtual_account'])
            ->assertRedirect(route('pembayaran.konfirmasi', $pesanan->pembayaran()->sole()));

        return $pesanan->pembayaran()->sole();
    }

    public function test_parent_pays_through_the_confirmation_page(): void
    {
        Notification::fake();
        $tutor = Tutor::factory()->siapDipesan()->denganAkun()->create();
        $pesanan = $this->pesananMenungguPembayaran(tutor: $tutor);
        $ortu = $this->wali($pesanan);
        $pembayaran = $this->mulaiBayar($pesanan);

        $this->actingAs($ortu)->get(route('pembayaran.konfirmasi', $pembayaran))
            ->assertOk()
            ->assertSeeText('Simulasi pembayaran - tidak ada uang asli')
            ->assertSeeText($pesanan->id_pesanan)
            ->assertSeeText($pesanan->tutor->nama)
            ->assertSeeText('4 pertemuan')
            ->assertSeeText('Biaya layanan')
            ->assertSeeText('Konfirmasi pembayaran');

        $this->actingAs($ortu)->post(route('pembayaran.konfirmasi.store', $pembayaran), ['hasil' => 'berhasil'])
            ->assertRedirect(route('pesanan.show', $pesanan))
            ->assertSessionHas('status', 'Pembayaran berhasil. Jadwal sesi sudah dibuat.');

        $pesanan->refresh();
        $this->assertSame(StatusPesanan::Dibayar, $pesanan->status);
        $this->assertSame(StatusPembayaran::Berhasil, $pembayaran->refresh()->status);
        $this->assertSame(StatusJadwal::Terisi, $pesanan->jadwal()->firstOrFail()->status);
        $this->assertSame(4, $pesanan->sesi()->count());
        $this->assertSame(1, $pesanan->komisi()->count());
        Notification::assertSentTo($tutor->akun, Pemberitahuan::class, fn (Pemberitahuan $n): bool => $n->jenis === JenisNotifikasi::PembayaranBerhasil);

        $this->actingAs($ortu)->get(route('pesanan.show', $pesanan))->assertOk()->assertSeeText('Pembayaran berhasil');
    }

    public function test_a_double_click_does_not_pay_twice(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();
        $ortu = $this->wali($pesanan);
        $pembayaran = $this->mulaiBayar($pesanan);

        foreach ([1, 2] as $klik) {
            $this->actingAs($ortu)->post(route('pembayaran.konfirmasi.store', $pembayaran), ['hasil' => 'berhasil'])
                ->assertSessionHas('status', 'Pembayaran berhasil. Jadwal sesi sudah dibuat.');
        }

        // Pressing "Bayar" again on the old page cannot start a second payment.
        $this->actingAs($ortu)->post(route('pesanan.bayar', $pesanan), ['metode' => 'qris'])->assertSessionHas('galat');

        $this->assertSame(1, $pesanan->pembayaran()->count());
        $this->assertSame(1, $pesanan->komisi()->count());
        $this->assertSame(4, $pesanan->sesi()->count());

        $this->actingAs($ortu)->get(route('pembayaran.konfirmasi', $pembayaran))
            ->assertRedirect(route('pesanan.show', $pesanan));
    }

    public function test_another_parent_cannot_open_or_confirm_the_payment(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();
        $pembayaran = $this->mulaiBayar($pesanan);
        $lain = AkunPengguna::factory()->ortu()->create();

        $this->actingAs($lain)->get(route('pembayaran.konfirmasi', $pembayaran))->assertForbidden();
        $this->actingAs($lain)->post(route('pembayaran.konfirmasi.store', $pembayaran), ['hasil' => 'berhasil'])->assertForbidden();
        $this->actingAs($lain)->post(route('pesanan.bayar', $pesanan), ['metode' => 'qris'])->assertForbidden();

        $this->assertSame(StatusPembayaran::Pending, $pembayaran->refresh()->status);
        $this->assertSame(StatusPesanan::MenungguPembayaran, $pesanan->refresh()->status);
    }

    public function test_a_payment_after_the_deadline_is_refused_and_the_order_cancelled(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();
        $pembayaran = $this->mulaiBayar($pesanan);
        $this->travelTo($pesanan->ditahan_hingga->addMinute());

        $this->actingAs($this->wali($pesanan))->post(route('pembayaran.konfirmasi.store', $pembayaran), ['hasil' => 'berhasil'])
            ->assertRedirect(route('pesanan.show', $pesanan))
            ->assertSessionHas('galat', fn (string $pesan): bool => str_contains($pesan, 'batas waktu pembayaran sudah lewat'));

        $this->assertSame(StatusPembayaran::Gagal, $pembayaran->refresh()->status);
        $this->assertSame(StatusPesanan::Batal, $pesanan->refresh()->status);
        $this->assertSame(0, $pesanan->komisi()->count());
    }

    public function test_a_failed_payment_can_be_retried_before_the_deadline(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();
        $ortu = $this->wali($pesanan);
        $pertama = $this->mulaiBayar($pesanan);

        $this->actingAs($ortu)->post(route('pembayaran.konfirmasi.store', $pertama), ['hasil' => 'gagal'])
            ->assertSessionHas('status', 'Pembayaran digagalkan. Anda bisa mencoba lagi sebelum batas waktu.');
        $this->assertSame(StatusPesanan::MenungguPembayaran, $pesanan->refresh()->status);

        $this->actingAs($ortu)->post(route('pesanan.bayar', $pesanan), ['metode' => 'qris']);
        $kedua = $pesanan->pembayaran()->where('status', StatusPembayaran::Pending)->sole();
        $this->actingAs($ortu)->post(route('pembayaran.konfirmasi.store', $kedua), ['hasil' => 'berhasil']);

        $this->assertSame(StatusPesanan::Dibayar, $pesanan->refresh()->status);
        $this->assertSame(StatusPembayaran::Gagal, $pertama->refresh()->status);
    }

    public function test_the_result_must_be_success_or_failure(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();
        $pembayaran = $this->mulaiBayar($pesanan);

        $this->actingAs($this->wali($pesanan))->post(route('pembayaran.konfirmasi.store', $pembayaran), ['hasil' => 'pending'])
            ->assertSessionHasErrors('hasil');

        $this->assertSame(StatusPembayaran::Pending, $pembayaran->refresh()->status);
    }

    public function test_the_webhook_works_in_production_and_still_checks_the_signature(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();
        $pembayaran = $this->mulaiBayar($pesanan);
        $isian = ['payment_id' => $pembayaran->id_pembayaran, 'order_id' => $pesanan->id_pesanan, 'status' => 'berhasil'];

        $this->postJson(route('webhooks.payment'), $isian + ['signature' => 'palsu'])->assertStatus(422);
        $this->assertSame(StatusPesanan::MenungguPembayaran, $pesanan->refresh()->status);

        $this->postJson(route('webhooks.payment'), $isian + ['signature' => TandaTanganWebhook::buat($pembayaran->id_pembayaran, $pesanan->id_pesanan, 'berhasil')])->assertOk();
        $this->assertSame(StatusPesanan::Dibayar, $pesanan->refresh()->status);
    }
}
