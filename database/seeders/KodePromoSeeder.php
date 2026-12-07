<?php

namespace Database\Seeders;

use App\Models\KodePromo;
use Illuminate\Database\Seeder;

/**
 * The partner's promo code for the report-card handout (CR-001). Safe to run
 * on every deploy: an existing BIMBEL10 is left exactly as the admin set it.
 */
class KodePromoSeeder extends Seeder
{
    public const KODE = 'BIMBEL10';

    public function run(): void
    {
        KodePromo::query()->firstOrCreate(['kode' => self::KODE], [
            'persentase' => 10,
            'kuota' => 50,
            'berlaku_dari' => now()->startOfYear()->toDateString(),
            'berlaku_sampai' => now()->addYear()->endOfYear()->toDateString(),
            'aktif' => true,
        ]);
    }
}
