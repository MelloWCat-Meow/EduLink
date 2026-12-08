<?php

namespace Tests\Feature\Qa;

use App\Listeners\CatatTautanQa;
use App\Models\AkunPengguna;
use App\Models\MataPelajaran;
use App\Models\Pesanan;
use App\Models\Siswa;
use App\Models\Tutor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

/**
 * The Mode QA switch: off unless EDULINK_QA=true, never in production, and
 * without it the app behaves exactly as on main.
 */
class ModeQaTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    public function test_everything_is_hidden_and_404_when_mode_qa_is_off(): void
    {
        config(['edulink.qa' => false]);
        $akun = AkunPengguna::factory()->ortu()->create();
        $pesanan = $this->pesananDibayar();
        $wali = $pesanan->siswa->wali;

        $this->get('/qa')->assertNotFound();
        $this->post(route('qa.masuk', $akun))->assertNotFound();
        $this->post(route('qa.atur-ulang'), ['yakin' => '1'])->assertNotFound();
        $this->post(route('qa.tugas'))->assertNotFound();
        $this->actingAs($wali)->post(route('qa.pesanan.majukan-sesi', $pesanan))->assertNotFound();

        $this->get(route('landing'))->assertOk()->assertDontSeeText('Lingkungan uji QA');
        $this->actingAs($wali)->get(route('pesanan.show', $pesanan))->assertOk()->assertDontSeeText('Alat QA');

        $this->assertSame(0, $pesanan->sesi()->where('waktu', '<', now())->count());
    }

    public function test_mode_qa_shows_the_ribbon_and_the_panel(): void
    {
        config(['edulink.qa' => true]);

        $this->get(route('landing'))->assertOk()->assertSeeText('Lingkungan uji QA, bukan production.')->assertSee(route('qa.panel'), false);
        $this->get(route('qa.panel'))->assertOk()->assertSeeText('Panel QA')->assertSeeText('orangtua123');
    }

    public function test_mode_qa_refuses_production_even_when_switched_on(): void
    {
        config(['edulink.qa' => true]);
        $this->app['env'] = 'production';

        $this->get('/qa')->assertNotFound();
        $this->get(route('landing'))->assertOk()->assertDontSeeText('Lingkungan uji QA');
    }

    /**
     * @return array<string, array{0: ?string, 1: string, 2: bool}>
     */
    public static function nilaiEnv(): array
    {
        return [
            'tidak diisi' => [null, 'local', false],
            'kosong' => ['', 'local', false],
            'false' => ['false', 'local', false],
            'true di local' => ['true', 'local', true],
            'true di testing' => ['true', 'testing', true],
            'true di production' => ['true', 'production', false],
            '1 di production' => ['1', 'production', false],
        ];
    }

    #[DataProvider('nilaiEnv')]
    public function test_the_config_reads_edulink_qa_and_never_turns_on_in_production(?string $nilai, string $appEnv, bool $harapan): void
    {
        $simpan = [];

        foreach (['EDULINK_QA' => $nilai, 'APP_ENV' => $appEnv] as $kunci => $isi) {
            $simpan[$kunci] = [$_SERVER[$kunci] ?? null, $_ENV[$kunci] ?? null, getenv($kunci)];

            if ($isi === null) {
                unset($_SERVER[$kunci], $_ENV[$kunci]);
                putenv($kunci);
            } else {
                $_SERVER[$kunci] = $_ENV[$kunci] = $isi;
                putenv($kunci.'='.$isi);
            }
        }

        try {
            $this->assertSame($harapan, (require config_path('edulink.php'))['qa']);
        } finally {
            foreach ($simpan as $kunci => [$server, $env, $proses]) {
                unset($_SERVER[$kunci], $_ENV[$kunci]);
                if ($server !== null) {
                    $_SERVER[$kunci] = $server;
                }
                if ($env !== null) {
                    $_ENV[$kunci] = $env;
                }
                putenv($proses === false ? $kunci : $kunci.'='.$proses);
            }
        }
    }

    public function test_today_is_a_valid_start_date_only_in_mode_qa(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 08:00'));
        $mapel = MataPelajaran::factory()->create(['kode_mapel' => 'MTK-SMP', 'nama' => 'Matematika', 'jenjang' => 'SMP']);
        $tutor = Tutor::factory()->siapDipesan(['tarif' => '80000.00', 'melayani_kunjungan' => false])->create();
        $tutor->mataPelajaran()->sync([$mapel->kode_mapel]);
        $tutor->jadwal()->update(['hari' => 'senin', 'jam' => '16:00:00']);
        $ortu = AkunPengguna::factory()->ortu()->create();
        $siswa = Siswa::factory()->for($ortu, 'wali')->create(['jenjang' => 'SMP']);

        $isian = ['id_siswa' => $siswa->id_siswa, 'kode_mapel' => 'MTK-SMP', 'id_jadwal' => $tutor->jadwal()->value('id_jadwal'), 'mode' => 'online', 'durasi' => 60, 'tanggal_mulai' => '2026-11-23', 'jumlah_pertemuan' => 2];

        config(['edulink.qa' => false]);
        $this->actingAs($ortu)->post(route('tutor.pesan.store', $tutor), $isian)->assertSessionHasErrors(['tanggal_mulai' => 'Tanggal mulai paling cepat besok.']);

        config(['edulink.qa' => true]);
        $this->actingAs($ortu)->post(route('tutor.pesan.store', $tutor), $isian)->assertOk()->assertSessionHasNoErrors();
        $this->actingAs($ortu)->post(route('tutor.pesan.store', $tutor), $isian + ['konfirmasi' => 1])->assertSessionHasNoErrors();

        $this->assertSame('2026-11-23', Pesanan::query()->sole()->tanggal_mulai->toDateString());

        // The other rules still apply: not before today, and on the slot's weekday.
        $this->actingAs($ortu)->post(route('tutor.pesan.store', $tutor), [...$isian, 'tanggal_mulai' => '2026-11-22'])->assertSessionHasErrors('tanggal_mulai');
    }

    public function test_the_panel_lists_the_latest_emailed_links_including_admin_resets(): void
    {
        config(['edulink.qa' => true]);
        Tutor::factory()->internal()->draf()->create(['kontak' => 'lestari@contoh.com']);
        AkunPengguna::factory()->admin()->create(['kontak' => 'admin@contoh.com']);

        $this->post(route('tutor.aktivasi.store'), ['kontak' => 'lestari@contoh.com']);
        $this->post(route('password.email'), ['kontak' => 'admin@contoh.com']);

        $this->get(route('qa.panel'))
            ->assertSeeText('Aktivasi tutor')
            ->assertSee('/aktivasi-tutor/', false)
            ->assertSeeText('Atur ulang kata sandi')
            ->assertSee('/lupa-kata-sandi/', false)
            ->assertSeeText('admin@contoh.com');
    }

    public function test_links_are_not_collected_when_mode_qa_is_off(): void
    {
        config(['edulink.qa' => false]);
        Tutor::factory()->internal()->draf()->create(['kontak' => 'lestari@contoh.com']);

        $this->post(route('tutor.aktivasi.store'), ['kontak' => 'lestari@contoh.com']);

        $this->assertSame([], CatatTautanQa::terbaru());
    }

    public function test_switching_account_signs_in_without_a_password(): void
    {
        config(['edulink.qa' => true]);
        $admin = AkunPengguna::factory()->admin()->create();
        $ortu = AkunPengguna::factory()->ortu()->create();

        $this->post(route('qa.masuk', $admin))->assertRedirect(route('admin.beranda'));
        $this->assertAuthenticatedAs($admin);

        $this->post(route('qa.masuk', $ortu))->assertRedirect(route('beranda'));
        $this->assertAuthenticatedAs($ortu);
    }
}
