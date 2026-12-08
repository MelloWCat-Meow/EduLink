<?php

namespace Tests\Feature\Qa;

use App\Enums\Kehadiran;
use App\Enums\MetodePembayaran;
use App\Enums\StatusJadwal;
use App\Enums\StatusJadwalUlang;
use App\Enums\StatusKonfirmasiSesi;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Exceptions\TransisiStatusTidakSah;
use App\Models\AkunPengguna;
use App\Models\Pesanan;
use App\Models\Tutor;
use App\Services\AlurPesanan;
use App\Services\JadwalUlang;
use App\Services\KonfirmasiSesi;
use App\Services\MesinWaktuQa;
use App\Services\PemrosesPembayaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

/**
 * Every time machine button only moves a time; the existing services then
 * make the status change, with the order timeline noting the QA step.
 */
class MesinWaktuQaTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    private AkunPengguna $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['edulink.qa' => true]);
        $this->travelTo(Carbon::parse('2026-11-20 10:00'));
        $this->admin = AkunPengguna::factory()->admin()->create();
    }

    private function pesananDuaSesi(): Pesanan
    {
        return $this->pesananDibayar(tutor: Tutor::factory()->siapDipesan()->denganAkun()->create(), ubah: ['jumlah_pertemuan' => 2]);
    }

    public function test_one_order_runs_from_paid_to_finished_with_manual_and_automatic_confirmation(): void
    {
        $pesanan = $this->pesananDuaSesi();
        $wali = $pesanan->siswa->wali;
        [$pertama, $kedua] = $pesanan->sesi()->orderBy('waktu')->get()->all();

        // Without the time machine the tutor has to wait for the session.
        try {
            app(AlurPesanan::class)->catatKehadiran($pertama, Kehadiran::Hadir);
            $this->fail('A future session should not be loggable.');
        } catch (TransisiStatusTidakSah) {
            $this->assertNull($pertama->refresh()->kehadiran);
        }

        $this->actingAs($this->admin)->get(route('admin.pesanan.show', $pesanan))
            ->assertOk()
            ->assertSeeText('Alat QA: mesin waktu')
            ->assertSeeText("Majukan sesi {$pertama->id_sesi} ke sekarang");
        $this->actingAs($pesanan->tutor->akun)->get(route('tutor.pesanan.show', $pesanan))->assertOk()->assertSeeText('Majukan semua sesi (2)');
        $this->actingAs($wali)->get(route('pesanan.show', $pesanan))->assertOk()->assertSeeText('Alat QA: mesin waktu');

        // Step 5: the first session's time has come; the tutor logs it and the parent confirms it.
        $this->actingAs($this->admin)->post(route('qa.sesi.majukan', $pertama))->assertSessionHas('status');
        $this->assertTrue($pertama->refresh()->waktu->isPast());
        app(AlurPesanan::class)->catatKehadiran($pertama, Kehadiran::Hadir);
        app(KonfirmasiSesi::class)->konfirmasi($pertama, $wali);

        // The second: every remaining session moved, logged, then the parent stays silent for 48 hours.
        $this->actingAs($wali)->post(route('qa.pesanan.majukan-sesi', $pesanan))->assertSessionHas('status');
        app(AlurPesanan::class)->catatKehadiran($kedua->refresh(), Kehadiran::TidakHadir);
        $this->assertSame(StatusKonfirmasiSesi::MenungguKonfirmasi, $kedua->refresh()->status_konfirmasi);

        $this->actingAs($wali)->post(route('qa.sesi.lewatkan-konfirmasi', $kedua))
            ->assertSessionHas('status', fn (string $pesan): bool => str_contains($pesan, '1 sesi dikonfirmasi otomatis'));

        $this->assertSame(StatusKonfirmasiSesi::DikonfirmasiOtomatis, $kedua->refresh()->status_konfirmasi);
        $this->assertSame('sistem', $kedua->dikonfirmasi_oleh);
        $this->assertSame(StatusPesanan::Selesai, $pesanan->refresh()->status);
        $this->assertSame(StatusJadwal::Tersedia, $pesanan->jadwal()->firstOrFail()->status);
        $this->assertSame(3, $pesanan->riwayat()->where('catatan', 'like', '[Alat QA]%')->count());

        // Step 8: the parent may now review.
        $this->actingAs($wali)->post(route('pesanan.ulasan', $pesanan), ['nilai' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, $pesanan->ulasan()->value('nilai'));
    }

    public function test_skipping_the_24_hour_hold_cancels_an_order_the_tutor_never_answered(): void
    {
        $pesanan = $this->pesananBaru();

        $this->actingAs($this->admin)->post(route('qa.pesanan.lewatkan-batas', $pesanan))
            ->assertSessionHas('status', fn (string $pesan): bool => str_contains($pesan, 'batal otomatis'));

        $pesanan->refresh();
        $this->assertSame(StatusPesanan::Batal, $pesanan->status);
        $this->assertSame(StatusJadwal::Tersedia, $pesanan->jadwal()->firstOrFail()->status);
        $this->assertStringStartsWith('Kedaluwarsa. Tutor tidak menjawab', $pesanan->riwayat()->latest('id')->value('catatan'));
    }

    public function test_skipping_the_24_hour_hold_cancels_an_unpaid_order(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();

        $this->actingAs($this->admin)->post(route('qa.pesanan.lewatkan-batas', $pesanan));

        $this->assertSame(StatusPesanan::Batal, $pesanan->refresh()->status);
        $this->assertStringStartsWith('Kedaluwarsa. Pembayaran tidak diterima', $pesanan->riwayat()->latest('id')->value('catatan'));
    }

    public function test_a_late_payment_is_refused_by_the_payment_rules(): void
    {
        $pesanan = $this->pesananMenungguPembayaran();
        $wali = $pesanan->siswa->wali;
        $pembayaran = app(PemrosesPembayaran::class)->mulai($pesanan, MetodePembayaran::Qris);

        $this->actingAs($wali)->get(route('pembayaran.konfirmasi', $pembayaran))->assertSeeText('Simulasikan pembayaran terlambat');

        $this->actingAs($wali)->post(route('qa.pembayaran.terlambat', $pembayaran))
            ->assertRedirect(route('pesanan.show', $pesanan))
            ->assertSessionHas('galat');

        $this->assertSame(StatusPembayaran::Gagal, $pembayaran->refresh()->status);
        $this->assertSame(StatusPesanan::Batal, $pesanan->refresh()->status);
        $this->assertSame(0, $pesanan->komisi()->count());
    }

    public function test_skipping_a_reschedule_deadline_expires_the_request_and_keeps_the_session(): void
    {
        $pesanan = $this->pesananDibayar();
        $sesi = $pesanan->sesi()->orderByDesc('waktu')->first();
        $permintaan = app(JadwalUlang::class)->ajukan($sesi, $pesanan->siswa->wali, $sesi->waktu->copy()->addDays(2), 'Ada acara keluarga.');

        $this->actingAs($this->admin)->post(route('qa.jadwal-ulang.lewatkan-batas', $permintaan))
            ->assertSessionHas('status', fn (string $pesan): bool => str_contains($pesan, '1 pengajuan kedaluwarsa'));

        $this->assertSame(StatusJadwalUlang::Kedaluwarsa, $permintaan->refresh()->status);
        $this->assertTrue($sesi->refresh()->waktu->equalTo($permintaan->waktu_lama));
    }

    public function test_running_the_scheduled_jobs_reports_each_one(): void
    {
        $kedaluwarsa = $this->pesananBaru();
        $this->travel(AlurPesanan::MASA_TAHAN_JAM + 1)->hours();

        $hasil = app(MesinWaktuQa::class)->jalankanTugas();

        $this->assertSame(MesinWaktuQa::TUGAS, array_keys($hasil));
        $this->assertStringContainsString('1', $hasil['edulink:lepas-penahanan']);
        $this->assertSame(StatusPesanan::Batal, $kedaluwarsa->refresh()->status);

        $this->actingAs($this->admin)->from(route('qa.panel'))->post(route('qa.tugas'))
            ->assertRedirect(route('qa.panel'))
            ->assertSessionHas('hasil_tugas');
    }

    public function test_buttons_refuse_states_they_do_not_fit_without_changing_anything(): void
    {
        $selesai = $this->pesananSelesai();
        $sesi = $selesai->sesi()->first();

        $this->actingAs($this->admin)->post(route('qa.pesanan.lewatkan-batas', $selesai))->assertSessionHas('galat');
        $this->actingAs($this->admin)->post(route('qa.sesi.majukan', $sesi))->assertSessionHas('galat');
        $this->actingAs($this->admin)->post(route('qa.sesi.lewatkan-konfirmasi', $sesi))->assertSessionHas('galat');

        $this->assertSame(StatusPesanan::Selesai, $selesai->refresh()->status);
        $this->assertSame(0, $selesai->riwayat()->where('catatan', 'like', '[Alat QA]%')->count());
    }

    public function test_the_time_machine_needs_a_signed_in_account(): void
    {
        $pesanan = $this->pesananBaru();

        $this->post(route('qa.pesanan.lewatkan-batas', $pesanan))->assertRedirect(route('login'));
        $this->assertSame(StatusPesanan::MenungguKonfirmasiTutor, $pesanan->refresh()->status);
    }
}
