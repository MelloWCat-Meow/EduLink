<?php

namespace Tests\Feature;

use App\Enums\StatusKonfirmasiSesi;
use App\Http\Middleware\JalankanTugasTerjadwal;
use App\Models\SesiPembelajaran;
use App\Services\KonfirmasiSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

/**
 * Without a scheduler process the jobs still run, piggybacking on page visits.
 */
class TugasTerjadwalTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    private function sesiMenunggu(): SesiPembelajaran
    {
        $pesanan = $this->pesananDibayar();
        $this->catatDanKonfirmasi($pesanan, 1, konfirmasi: false);

        return $pesanan->sesi()->whereNotNull('kehadiran')->sole();
    }

    public function test_a_page_visit_runs_the_overdue_jobs_at_most_once_a_minute(): void
    {
        $pertama = $this->sesiMenunggu();
        $this->travel(KonfirmasiSesi::BATAS_JAM + 1)->hours();

        $this->get(route('landing'))->assertOk();
        $this->assertSame(StatusKonfirmasiSesi::DikonfirmasiOtomatis, $pertama->refresh()->status_konfirmasi);

        // Another session becomes overdue within the same minute: it waits for the next run.
        $kedua = $this->sesiMenunggu();
        $kedua->forceFill(['dicatat_pada' => now()->subHours(KonfirmasiSesi::BATAS_JAM + 1)])->save();
        $this->get(route('landing'))->assertOk();
        $this->assertSame(StatusKonfirmasiSesi::MenungguKonfirmasi, $kedua->refresh()->status_konfirmasi);

        $this->travel(JalankanTugasTerjadwal::JEDA + 1)->seconds();
        $this->get(route('landing'))->assertOk();
        $this->assertSame(StatusKonfirmasiSesi::DikonfirmasiOtomatis, $kedua->refresh()->status_konfirmasi);
    }
}
