<?php

namespace App\Http\Controllers\Ortu;

use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ortu\KonfirmasiPembayaranRequest;
use App\Models\Pembayaran;
use App\Services\PemrosesPembayaran;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The simulated checkout: no real gateway is connected, so the parent confirms
 * the payment here. The result goes through PemrosesPembayaran exactly like a
 * gateway webhook, so the same rules apply: a late payment is refused, a
 * second click cannot pay twice, and the commission is fixed when the order
 * is marked paid.
 */
class KonfirmasiPembayaranController extends Controller
{
    public function show(Pembayaran $pembayaran): View|RedirectResponse
    {
        $pembayaran->load('pesanan.tutor', 'pesanan.siswa', 'pesanan.mapel', 'pesanan.promo');

        if ($pembayaran->status !== StatusPembayaran::Pending) {
            return redirect()->route('pesanan.show', $pembayaran->id_pesanan)
                ->with('status', 'Pembayaran '.$pembayaran->id_pembayaran.' sudah diproses.');
        }

        if ($pembayaran->pesanan->status !== StatusPesanan::MenungguPembayaran) {
            return redirect()->route('pesanan.show', $pembayaran->id_pesanan)
                ->with('galat', 'Pesanan ini sudah tidak menunggu pembayaran.');
        }

        return view('ortu.pembayaran.konfirmasi', ['pembayaran' => $pembayaran, 'pesanan' => $pembayaran->pesanan]);
    }

    public function store(KonfirmasiPembayaranRequest $request, Pembayaran $pembayaran, PemrosesPembayaran $pemroses): RedirectResponse
    {
        $hasil = $pemroses->terimaNotifikasi(
            $pembayaran->id_pembayaran,
            $pembayaran->id_pesanan,
            StatusPembayaran::from($request->validated('hasil')),
        );

        $redirect = redirect()->route('pesanan.show', $hasil->id_pesanan);

        if ($hasil->status === StatusPembayaran::Berhasil) {
            return $redirect->with('status', 'Pembayaran berhasil. Jadwal sesi sudah dibuat.');
        }

        $pesanan = $hasil->pesanan()->firstOrFail();

        if ($pesanan->status === StatusPesanan::MenungguPembayaran) {
            return $redirect->with('status', 'Pembayaran digagalkan. Anda bisa mencoba lagi sebelum batas waktu.');
        }

        return $redirect->with('galat', $pesanan->status === StatusPesanan::Batal
            ? 'Pembayaran tidak diterima karena batas waktu pembayaran sudah lewat, jadi pesanan dibatalkan otomatis.'
            : "Pembayaran tidak diterima karena pesanan berstatus \"{$pesanan->status->label()}\".");
    }
}
