<?php

namespace Tests\Feature\Qa;

use App\Enums\StatusPengembalian;
use App\Enums\StatusPesanan;
use App\Enums\StatusVerifikasiTutor;
use App\Models\AkunPengguna;
use App\Models\KodePromo;
use App\Models\PengembalianDana;
use App\Models\Pesanan;
use App\Models\Tutor;
use Database\Seeders\DataQaSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AturUlangQaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Not RefreshDatabase: the reset runs migrate:fresh (see AturUlangDataTest).
        $this->artisan('migrate')->run();
        Storage::fake('local');
        config(['edulink.qa' => true]);
    }

    public function test_the_panel_reset_needs_confirmation_then_rebuilds_sample_and_qa_data(): void
    {
        $lama = AkunPengguna::factory()->ortu()->create(['kontak' => 'penguji.lama@contoh.com']);
        $this->actingAs($lama);

        $this->post(route('qa.atur-ulang'))->assertSessionHasErrors('yakin');
        $this->assertModelExists($lama);

        $this->post(route('qa.atur-ulang'), ['yakin' => '1'])
            ->assertRedirect(route('qa.panel'))
            ->assertSessionHas('status');

        $this->assertGuest();
        $this->assertDatabaseMissing('akun_pengguna', ['kontak' => 'penguji.lama@contoh.com']);
        $this->assertTrue(AkunPengguna::query()->where('kontak', 'admin@edulink.test')->exists());

        // The QA data on top of the sample data.
        $this->assertSame(['BIMBEL10', 'QAHAMPIRHABIS', 'QAKEDALUWARSA', 'QANONAKTIF'], KodePromo::query()->orderBy('kode')->pluck('kode')->all());
        $hampirHabis = KodePromo::query()->where('kode', 'QAHAMPIRHABIS')->sole();
        $this->assertSame(1, $hampirHabis->kuota - $hampirHabis->jumlahTerpakai());
        $this->assertTrue(KodePromo::query()->where('kode', 'QAKEDALUWARSA')->sole()->berlaku_sampai->isPast());
        $this->assertFalse(KodePromo::query()->where('kode', 'QANONAKTIF')->sole()->aktif);
        $this->assertSame(StatusVerifikasiTutor::Ditolak, Tutor::query()->where('kontak', 'bayu.firmansyah@edulink.test')->sole()->status_verifikasi);
        $this->assertTrue(PengembalianDana::query()->where('status', StatusPengembalian::PerluDiproses)->exists());

        // Every step of the flow has an order to start from.
        foreach ([StatusPesanan::MenungguKonfirmasiTutor, StatusPesanan::MenungguPembayaran, StatusPesanan::Dibayar, StatusPesanan::Selesai, StatusPesanan::Ditolak, StatusPesanan::Batal] as $status) {
            $this->assertTrue(Pesanan::query()->where('status', $status)->exists(), $status->value);
        }

        // Parents without any order, for BIMBEL10.
        $this->assertTrue(AkunPengguna::query()->where('kontak', 'agus.setiawan@edulink.test')->whereDoesntHave('siswa.pesanan')->exists());
    }

    public function test_the_qa_data_is_added_only_once(): void
    {
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        $jumlah = [Pesanan::query()->count(), KodePromo::query()->count()];

        $this->assertFalse(DataQaSeeder::jalankan());
        $this->post(route('qa.siapkan-data'))->assertSessionHas('status', fn (string $pesan): bool => str_starts_with($pesan, 'Data QA sudah ada'));

        $this->assertSame($jumlah, [Pesanan::query()->count(), KodePromo::query()->count()]);

        // The panel and an order page render with the full data set, signed in or not.
        $this->get(route('qa.panel'))->assertOk()->assertSeeText('admin@edulink.test')->assertSeeText('Masuk dulu untuk memakai mesin waktu.');
        $admin = AkunPengguna::query()->where('kontak', 'admin@edulink.test')->sole();
        $this->actingAs($admin)->get(route('qa.panel'))->assertOk()->assertSeeText('Lewatkan 24 jam');
        $dibayar = Pesanan::query()->where('status', StatusPesanan::Dibayar)->firstOrFail();
        $this->actingAs($admin)->get(route('admin.pesanan.show', $dibayar))->assertOk()->assertSeeText('Alat QA: mesin waktu');
    }

    public function test_without_mode_qa_the_seeder_adds_no_qa_data(): void
    {
        config(['edulink.qa' => false]);

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertSame(['BIMBEL10'], KodePromo::query()->pluck('kode')->all());
        $this->assertSame(StatusVerifikasiTutor::Menunggu, Tutor::query()->where('kontak', 'bayu.firmansyah@edulink.test')->sole()->status_verifikasi);
    }
}
