<?php

namespace App\Console\Commands;

use App\Services\KonfirmasiSesi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('edulink:konfirmasi-otomatis')]
#[Description('Konfirmasi otomatis sesi yang tidak dijawab orang tua dalam 48 jam')]
class KonfirmasiSesiOtomatis extends Command
{
    public function handle(KonfirmasiSesi $konfirmasiSesi): int
    {
        $jumlah = $konfirmasiSesi->konfirmasiOtomatis();
        $this->components->info("{$jumlah} sesi dikonfirmasi otomatis (dicatat lebih dari ".KonfirmasiSesi::BATAS_JAM.' jam lalu dan belum dijawab).');

        return self::SUCCESS;
    }
}
