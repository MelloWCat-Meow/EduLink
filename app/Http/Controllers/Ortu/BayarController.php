<?php

namespace App\Http\Controllers\Ortu;

use App\Enums\MetodePembayaran;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ortu\BayarRequest;
use App\Models\Pesanan;
use App\Services\PemrosesPembayaran;
use Illuminate\Http\RedirectResponse;

class BayarController extends Controller
{
    /**
     * Opens a payment attempt (or reuses the pending one) and sends the parent
     * to the simulated checkout to confirm it.
     */
    public function __invoke(BayarRequest $request, Pesanan $pesanan, PemrosesPembayaran $pemroses): RedirectResponse
    {
        $pembayaran = $pemroses->mulai($pesanan, MetodePembayaran::from($request->input('metode')));

        return redirect()->route('pembayaran.konfirmasi', $pembayaran);
    }
}
