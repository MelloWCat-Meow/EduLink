<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KodePromoRequest;
use App\Models\KodePromo;
use App\Models\Pesanan;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Promo codes for a parent's first order (CR-001). Every change applies to
 * orders made afterwards; orders already made keep the discount fixed on
 * them. A code any order ever carried is switched off, never deleted.
 */
class KodePromoController extends Controller
{
    public function index(): View
    {
        $daftarPromo = KodePromo::query()
            ->withCount(['pesanan as jumlah_terpakai' => fn ($pesanan) => $pesanan->memakaiPromo()])
            ->withCount('pesanan as jumlah_pernah')
            ->orderByDesc('aktif')
            ->orderByDesc('created_at')
            ->get();

        return view('admin.promo.index', ['daftarPromo' => $daftarPromo]);
    }

    public function store(KodePromoRequest $request): RedirectResponse
    {
        $promo = KodePromo::query()->create($request->validated() + ['aktif' => true]);

        return redirect()->route('admin.promo.index')->with('status', "Kode {$promo->kode} dibuat dan langsung aktif.");
    }

    public function edit(KodePromo $promo): View
    {
        return view('admin.promo.edit', [
            'promo' => $promo,
            'terpakai' => $promo->jumlahTerpakai(),
            'pesananTerakhir' => Pesanan::query()->where('id_promo', $promo->id_promo)->with(['siswa.wali'])->latest()->limit(10)->get(),
        ]);
    }

    public function update(KodePromoRequest $request, KodePromo $promo): RedirectResponse
    {
        $promo->update($request->validated());

        return redirect()->route('admin.promo.edit', $promo)->with('status', "Kode {$promo->kode} diubah. Pesanan yang sudah dibuat tetap memakai potongan lamanya.");
    }

    public function aktifkan(KodePromo $promo): RedirectResponse
    {
        $promo->update(['aktif' => true]);

        return back()->with('status', "Kode {$promo->kode} aktif lagi.");
    }

    public function nonaktifkan(KodePromo $promo): RedirectResponse
    {
        $promo->update(['aktif' => false]);

        return back()->with('status', "Kode {$promo->kode} dinonaktifkan. Pesanan yang sudah memakainya tidak berubah.");
    }

    public function destroy(KodePromo $promo): RedirectResponse
    {
        if ($promo->pernahDipakai()) {
            return back()->with('galat', "Kode {$promo->kode} sudah pernah dipakai, jadi tidak bisa dihapus. Nonaktifkan saja.");
        }

        $promo->delete();

        return redirect()->route('admin.promo.index')->with('status', "Kode {$promo->kode} dihapus.");
    }
}
