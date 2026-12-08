<?php

namespace Database\Seeders;

use App\Models\AkunPengguna;
use App\Support\ModeQa;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Model events stay on: AkunPengguna and Siswa generate their
     * AK0001 / S0001 / ORD-2026-000001 keys in a "creating" listener.
     */
    public function run(): void
    {
        // Added after the first deploy, so it runs even on a database that is
        // already seeded. It creates the code only when it does not exist yet.
        $this->call(KodePromoSeeder::class);

        // Idempotent: the seeders use create(), so skip when data already exists.
        // Deploys then never duplicate or wipe data; use migrate:fresh --seed to reset.
        if (AkunPengguna::query()->exists()) {
            $this->command?->info('Database already seeded, skipping.');

            return;
        }

        $this->call([
            AkunPenggunaSeeder::class,
            SiswaSeeder::class,
            MataPelajaranSeeder::class,
            TutorSeeder::class,
            PesananContohSeeder::class,
            DataUjiTambahanSeeder::class,
        ]);

        // QA branch: extra data for every step of the flow (see DataQaSeeder).
        if (ModeQa::aktif()) {
            $this->call(DataQaSeeder::class);
        }
    }
}
