<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CR-001: promo codes for a parent's first paid order. The discount is
     * borne by the platform; total_biaya stays the gross price and potongan is
     * the discount fixed when the order was made, so later changes to the code
     * never touch old orders.
     */
    public function up(): void
    {
        Schema::create('kode_promo', function (Blueprint $table) {
            $table->string('id_promo', 10)->primary();
            $table->string('kode', 20)->unique();
            $table->decimal('persentase', 5, 2);
            // Maximum number of orders that may use the code; NULL = no limit.
            // Use is counted from live orders, not from a stored counter.
            $table->unsignedInteger('kuota')->nullable();
            $table->date('berlaku_dari');
            $table->date('berlaku_sampai');
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        $this->tanpaViewLaporan(function (): void {
            Schema::table('pesanan', function (Blueprint $table) {
                $table->string('id_promo', 10)->nullable()->after('total_biaya');
                $table->decimal('potongan', 12, 2)->default(0)->after('id_promo');

                $table->foreign('id_promo')->references('id_promo')->on('kode_promo')->cascadeOnUpdate()->restrictOnDelete();
            });
        });

        if ($this->didukung()) {
            foreach ($this->aturan() as $nama => [$tabel, $kondisi]) {
                DB::statement("ALTER TABLE {$tabel} ADD CONSTRAINT {$nama} CHECK ({$kondisi})");
            }
        }
    }

    public function down(): void
    {
        if ($this->didukung()) {
            foreach (array_reverse($this->aturan()) as $nama => [$tabel]) {
                DB::statement("ALTER TABLE {$tabel} DROP CONSTRAINT {$nama}");
            }
        }

        $this->tanpaViewLaporan(function (): void {
            Schema::table('pesanan', function (Blueprint $table) {
                $table->dropForeign(['id_promo']);
                $table->dropColumn(['id_promo', 'potongan']);
            });
        });

        Schema::dropIfExists('kode_promo');
    }

    /**
     * SQLite rebuilds pesanan to add or drop a foreign key, which fails while
     * the report views read the table. The views are dropped first and made
     * again from their own migration (2026_11_28_222543) afterwards.
     */
    private function tanpaViewLaporan(Closure $ubah): void
    {
        $view = require database_path('migrations/2026_11_28_222543_create_report_views.php');

        $view->down();
        $ubah();
        $view->up();
    }

    /**
     * MySQL/MariaDB only, like 2026_11_28_222542_add_check_constraints.
     */
    private function didukung(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * @return array<string, array{0: string, 1: string}> constraint name => [table, condition]
     */
    private function aturan(): array
    {
        return [
            'chk_promo_persentase' => ['kode_promo', 'persentase BETWEEN 1 AND 100'],
            'chk_promo_kuota' => ['kode_promo', 'kuota IS NULL OR kuota >= 0'],
            'chk_promo_masa' => ['kode_promo', 'berlaku_sampai >= berlaku_dari'],
            'chk_pesanan_potongan' => ['pesanan', 'potongan >= 0 AND potongan <= total_biaya'],
        ];
    }
};
