@use('App\Support\Format')

<x-dasbor.layout :title="'Kode promo '.$promo->kode">
    <a href="{{ route('admin.promo.index') }}" class="tautan mb-4 inline-block">Kembali ke daftar kode promo</a>
    <x-dasbor.judul :title="'Kode '.$promo->kode" :note="$terpakai.' dari '.($promo->kuota ?? 'tanpa batas').' terpakai'">
        <x-slot:actions><x-dasbor.label :tone="$promo->aktif ? 'baik' : 'buruk'">{{ $promo->aktif ? 'Aktif' : 'Nonaktif' }}</x-dasbor.label></x-slot:actions>
    </x-dasbor.judul>

    <div class="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] lg:items-start">
        <div class="space-y-8">
            <x-dasbor.panel heading="Ubah kode">
                <form method="post" action="{{ route('admin.promo.update', $promo) }}" class="space-y-5" novalidate>
                    @csrf
                    @method('put')
                    @include('admin.promo._isian', ['promo' => $promo])
                    <p class="text-[0.875rem] text-pensil-muda">Perubahan berlaku untuk pesanan baru. Pesanan yang sudah dibuat tetap memakai potongan yang tercatat padanya.</p>
                    <button type="submit" class="tombol">Simpan perubahan</button>
                </form>
            </x-dasbor.panel>

            <x-dasbor.panel heading="Status kode">
                <div class="flex flex-wrap items-center gap-3">
                    @if ($promo->aktif)
                        <form method="post" action="{{ route('admin.promo.nonaktifkan', $promo) }}">
                            @csrf
                            <button type="submit" class="tombol-garis tombol-bahaya">Nonaktifkan kode</button>
                        </form>
                    @else
                        <form method="post" action="{{ route('admin.promo.aktifkan', $promo) }}">
                            @csrf
                            <button type="submit" class="tombol">Aktifkan kode</button>
                        </form>
                    @endif

                    @if ($pesananTerakhir->isEmpty())
                        <form method="post" action="{{ route('admin.promo.destroy', $promo) }}">
                            @csrf
                            @method('delete')
                            <button type="submit" class="tombol-garis tombol-bahaya">Hapus kode</button>
                        </form>
                    @endif
                </div>
                <p class="mt-3 text-[0.875rem] text-pensil-muda">
                    {{ $pesananTerakhir->isEmpty() ? 'Kode yang belum pernah dipakai boleh dihapus.' : 'Kode ini sudah pernah dipakai, jadi tidak bisa dihapus. Nonaktifkan saja bila tidak dipakai lagi.' }}
                </p>
            </x-dasbor.panel>
        </div>

        <x-dasbor.panel heading="Pesanan terakhir dengan kode ini">
            @if ($pesananTerakhir->isEmpty())
                <x-dasbor.kosong message="Belum ada pesanan yang memakai kode ini." />
            @else
                <div class="overflow-x-auto">
                    <table class="tabel">
                        <thead><tr><th scope="col">Pesanan</th><th scope="col">Orang tua</th><th scope="col">Status</th><th scope="col" class="text-right">Potongan</th></tr></thead>
                        <tbody>
                            @foreach ($pesananTerakhir as $pesanan)
                                <tr>
                                    <td><a href="{{ route('admin.pesanan.show', $pesanan) }}" class="tautan angka">{{ $pesanan->id_pesanan }}</a></td>
                                    <td>{{ $pesanan->siswa->wali->nama }}</td>
                                    <td><x-dasbor.status :status="$pesanan->status" /></td>
                                    <td class="angka text-right">{{ Format::rupiah($pesanan->potongan) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-dasbor.panel>
    </div>
</x-dasbor.layout>
