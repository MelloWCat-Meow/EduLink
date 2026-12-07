<?php

namespace Database\Factories;

use App\Models\KodePromo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KodePromo>
 */
class KodePromoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => 'PROMO'.fake()->unique()->numerify('####'),
            'persentase' => 10,
            'kuota' => 50,
            'berlaku_dari' => now()->subMonth()->toDateString(),
            'berlaku_sampai' => now()->addMonth()->toDateString(),
            'aktif' => true,
        ];
    }

    public function nonaktif(): static
    {
        return $this->state(['aktif' => false]);
    }
}
