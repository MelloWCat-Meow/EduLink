<?php

namespace Tests\Feature\Admin;

use App\Models\AkunPengguna;
use App\Models\KodePromo;
use App\Models\Tutor;
use App\Services\AlurPesanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatPesanan;
use Tests\TestCase;

class KodePromoAdminTest extends TestCase
{
    use MembuatPesanan, RefreshDatabase;

    private AkunPengguna $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-20 10:00'));
        $this->admin = AkunPengguna::factory()->admin()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function isian(array $ubah = []): array
    {
        return ['kode' => 'rapor 2026', 'persentase' => '10', 'kuota' => '50', 'berlaku_dari' => '2026-11-01', 'berlaku_sampai' => '2027-12-31', ...$ubah];
    }

    public function test_only_admins_reach_the_promo_pages(): void
    {
        $promo = KodePromo::factory()->create();

        $this->get(route('admin.promo.index'))->assertRedirect(route('login'));

        foreach ([AkunPengguna::factory()->ortu()->create(), Tutor::factory()->siapDipesan()->denganAkun()->create()->akun] as $bukanAdmin) {
            $this->actingAs($bukanAdmin)->get(route('admin.promo.index'))->assertForbidden();
            $this->actingAs($bukanAdmin)->get(route('admin.promo.edit', $promo))->assertForbidden();
            $this->actingAs($bukanAdmin)->post(route('admin.promo.store'), $this->isian())->assertForbidden();
            $this->actingAs($bukanAdmin)->post(route('admin.promo.nonaktifkan', $promo))->assertForbidden();
            $this->actingAs($bukanAdmin)->delete(route('admin.promo.destroy', $promo))->assertForbidden();
        }

        $this->assertDatabaseCount('kode_promo', 1);
        $this->assertTrue($promo->refresh()->aktif);

        $this->actingAs($this->admin)->get(route('admin.promo.index'))
            ->assertOk()
            ->assertSeeText($promo->kode)
            ->assertSee(route('admin.promo.index'), false);
    }

    public function test_admin_creates_a_code_written_in_capitals_without_spaces(): void
    {
        $this->actingAs($this->admin)->post(route('admin.promo.store'), $this->isian())
            ->assertRedirect(route('admin.promo.index'))
            ->assertSessionHas('status', 'Kode RAPOR2026 dibuat dan langsung aktif.');

        $promo = KodePromo::query()->sole();
        $this->assertSame('RAPOR2026', $promo->kode);
        $this->assertSame('10.00', $promo->persentase);
        $this->assertSame(50, $promo->kuota);
        $this->assertTrue($promo->aktif);

        // Same code again, and invalid input, are refused with clear messages.
        $this->actingAs($this->admin)->post(route('admin.promo.store'), $this->isian())->assertSessionHasErrors(['kode' => 'Kode ini sudah ada. Pakai kode lain.']);
        $this->actingAs($this->admin)->post(route('admin.promo.store'), $this->isian(['kode' => 'HEMAT-10', 'persentase' => '100', 'berlaku_sampai' => '2026-10-01']))
            ->assertSessionHasErrors(['kode', 'persentase', 'berlaku_sampai']);

        // No quota means no limit.
        $this->actingAs($this->admin)->post(route('admin.promo.store'), $this->isian(['kode' => 'TANPABATAS', 'kuota' => '']))->assertSessionHasNoErrors();
        $this->assertNull(KodePromo::query()->where('kode', 'TANPABATAS')->value('kuota'));
    }

    public function test_the_list_shows_uses_against_the_quota(): void
    {
        $promo = KodePromo::factory()->create(['kode' => 'BIMBEL10', 'kuota' => 50]);
        $this->pesananBaru(ubah: ['kode_promo' => 'BIMBEL10']);
        $batal = $this->pesananBaru(ubah: ['kode_promo' => 'BIMBEL10']);
        app(AlurPesanan::class)->tolak($batal, 'Penuh.');

        $this->actingAs($this->admin)->get(route('admin.promo.index'))->assertSeeText('1 / 50');
        $this->actingAs($this->admin)->get(route('admin.promo.edit', $promo))->assertOk()->assertSeeText('1 dari 50 terpakai');
    }

    public function test_changing_a_code_leaves_old_orders_and_keeps_the_quota_above_its_use(): void
    {
        $promo = KodePromo::factory()->create(['kode' => 'BIMBEL10', 'persentase' => 10, 'kuota' => 5]);
        $pesanan = $this->pesananBaru(ubah: ['kode_promo' => 'BIMBEL10']);
        $this->pesananBaru(ubah: ['kode_promo' => 'BIMBEL10']);
        $potonganLama = $pesanan->potongan;

        $this->actingAs($this->admin)->put(route('admin.promo.update', $promo), $this->isian(['persentase' => '25', 'kuota' => '1']))
            ->assertSessionHasErrors(['kuota' => 'Kuota tidak boleh di bawah pemakaian sekarang (2 pesanan).']);

        $this->actingAs($this->admin)->put(route('admin.promo.update', $promo), $this->isian(['kode' => 'GANTI', 'persentase' => '25', 'kuota' => '2']))
            ->assertRedirect(route('admin.promo.edit', $promo))
            ->assertSessionHasNoErrors();

        $promo->refresh();
        $this->assertSame('BIMBEL10', $promo->kode);
        $this->assertSame('25.00', $promo->persentase);
        $this->assertSame($potonganLama, $pesanan->refresh()->potongan);
    }

    public function test_switching_off_and_on(): void
    {
        $promo = KodePromo::factory()->create();

        $this->actingAs($this->admin)->post(route('admin.promo.nonaktifkan', $promo))->assertSessionHas('status');
        $this->assertFalse($promo->refresh()->aktif);

        $this->actingAs($this->admin)->post(route('admin.promo.aktifkan', $promo))->assertSessionHas('status');
        $this->assertTrue($promo->refresh()->aktif);
    }

    public function test_a_code_ever_used_cannot_be_deleted_but_an_unused_one_can(): void
    {
        $dipakai = KodePromo::factory()->create(['kode' => 'BIMBEL10']);
        $pesanan = $this->pesananBaru(ubah: ['kode_promo' => 'BIMBEL10']);
        app(AlurPesanan::class)->tolak($pesanan, 'Penuh.');
        $kosong = KodePromo::factory()->create();

        $this->actingAs($this->admin)->delete(route('admin.promo.destroy', $dipakai))
            ->assertSessionHas('galat', 'Kode BIMBEL10 sudah pernah dipakai, jadi tidak bisa dihapus. Nonaktifkan saja.');
        $this->assertModelExists($dipakai);

        $this->actingAs($this->admin)->delete(route('admin.promo.destroy', $kosong))->assertRedirect(route('admin.promo.index'));
        $this->assertModelMissing($kosong);
    }
}
