<?php

namespace App\Http\Controllers;

use App\Models\DokumenVerifikasi;
use App\Support\BerkasContoh;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a verification document from the private disk. The route checks
 * DokumenVerifikasiPolicy first: the owning tutor and admins only.
 */
class BerkasDokumenController extends Controller
{
    public function __invoke(DokumenVerifikasi $dokumen): StreamedResponse|Response
    {
        $disk = Storage::disk('local');
        $nama = $dokumen->jenis->value.'-'.$dokumen->id_tutor.'.'.pathinfo($dokumen->berkas, PATHINFO_EXTENSION);
        $header = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        // On a host without a persistent volume (Railway) uploaded and seeded
        // files are gone after a redeploy. Say so instead of an error page.
        if (! $disk->exists($dokumen->berkas)) {
            return response(BerkasContoh::pdf('Berkas tidak ditemukan', 'Berkas asli tidak ada lagi di server. Minta tutor mengunggah ulang.'), 200, $header + [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="berkas-tidak-ditemukan.pdf"',
            ]);
        }

        return $disk->response($dokumen->berkas, $nama, $header, 'inline');
    }
}
