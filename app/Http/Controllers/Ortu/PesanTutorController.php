<?php

namespace App\Http\Controllers\Ortu;

use App\Enums\StatusJadwal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ortu\PesanTutorRequest;
use App\Models\KodePromo;
use App\Models\Tutor;
use App\Services\AlurPesanan;
use App\Services\PromoPesanan;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Booking in two steps: fill the form, check the total, then confirm.
 */
class PesanTutorController extends Controller
{
    public function create(Request $request, string $tutor): View
    {
        $tutor = $this->tutorTampil($tutor);

        return view('ortu.pesan.create', [
            'tutor' => $tutor,
            'daftarAnak' => $request->user()->siswa()->orderBy('id_siswa')->get(),
            'jadwalTersedia' => $tutor->jadwal->where('status', StatusJadwal::Tersedia)->sortBy(fn ($jadwal) => $jadwal->hari->isoWeekday())->values(),
        ]);
    }

    public function store(PesanTutorRequest $request, Tutor $tutor, AlurPesanan $alurPesanan): View|RedirectResponse
    {
        abort_unless($tutor->isListed(), 404);

        $data = $request->dataPesanan();

        if (! $request->boolean('konfirmasi')) {
            $total = AlurPesanan::hitungTotal((string) $tutor->profil->tarif, $data['durasi'], $data['jumlah_pertemuan']);
            $promo = $data['kode_promo'] ? KodePromo::query()->where('kode', $data['kode_promo'])->firstOrFail() : null;
            $potongan = $promo ? PromoPesanan::potongan($total, $promo) : '0.00';

            return view('ortu.pesan.konfirmasi', [
                'tutor' => $tutor,
                'data' => $data,
                'jadwal' => $tutor->jadwal()->findOrFail($data['id_jadwal']),
                'total' => $total,
                'promo' => $promo,
                'potongan' => $potongan,
                'dibayar' => bcsub($total, $potongan, 2),
            ]);
        }

        $pesanan = $alurPesanan->buat($data, $request->user());
        $promo = $pesanan->punyaPotongan() ? ' Kode promo '.$data['kode_promo'].' dipakai: potongan '.Format::rupiah($pesanan->potongan).'.' : '';

        return redirect()->route('pesanan.show', $pesanan)
            ->with('status', 'Pesanan '.$pesanan->id_pesanan.' terkirim.'.$promo.' Tutor punya waktu '.AlurPesanan::MASA_TAHAN_JAM.' jam untuk menerima.');
    }

    private function tutorTampil(string $idTutor): Tutor
    {
        return Tutor::query()->tampil()
            ->with(['profil', 'mataPelajaran' => fn ($mapel) => $mapel->orderBy('jenjang')->orderBy('nama'), 'jadwal' => fn ($jadwal) => $jadwal->orderBy('jam')])
            ->findOrFail($idTutor);
    }
}
