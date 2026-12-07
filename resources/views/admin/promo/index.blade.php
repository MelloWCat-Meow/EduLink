@use('App\Support\Format')

<x-dasbor.layout title="Kode promo">
    <x-dasbor.judul title="Kode promo" note="potongan untuk pesanan pertama orang tua, ditanggung platform" />

    <div class="grid grid-cols-[minmax(0,1fr)] gap-8 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] xl:items-start">
        <x-dasbor.panel heading="Daftar kode">
            @if ($daftarPromo->isEmpty())
                <x-dasbor.kosong message="Belum ada kode promo. Buat kode di formulir samping." />
            @else
                <div class="overflow-x-auto">
                    <table class="tabel">
                        <thead><tr><th scope="col">Kode</th><th scope="col" class="text-right">Potongan</th><th scope="col" class="text-right">Terpakai / kuota</th><th scope="col">Berlaku</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                        <tbody>
                            @foreach ($daftarPromo as $promo)
                                <tr>
                                    <td class="angka font-bold">{{ $promo->kode }}</td>
                                    <td class="angka text-right">{{ $promo->persenLabel() }}</td>
                                    <td class="angka text-right whitespace-nowrap">{{ $promo->jumlah_terpakai }} / {{ $promo->kuota ?? '∞' }}</td>
                                    <td class="whitespace-nowrap">{{ Format::tanggalPendek($promo->berlaku_dari) }} – {{ Format::tanggalPendek($promo->berlaku_sampai) }}</td>
                                    <td><x-dasbor.label :tone="$promo->aktif ? 'baik' : 'buruk'">{{ $promo->aktif ? 'Aktif' : 'Nonaktif' }}</x-dasbor.label></td>
                                    <td class="whitespace-nowrap">
                                        <a href="{{ route('admin.promo.edit', $promo) }}" class="tombol-garis min-h-10">Ubah<span class="sr-only"> {{ $promo->kode }}</span></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-[0.875rem] text-pensil-muda">Terpakai = pesanan yang masih berjalan, sudah dibayar, atau selesai. Pesanan yang ditolak, dibatalkan, atau kedaluwarsa sebelum dibayar mengembalikan kuotanya.</p>
            @endif
        </x-dasbor.panel>

        <x-dasbor.panel heading="Buat kode baru">
            <form method="post" action="{{ route('admin.promo.store') }}" class="space-y-5" novalidate>
                @csrf
                <x-dasbor.field name="kode" label="Kode" hint="Huruf dan angka saja, 3 sampai 20 karakter. Ditulis dengan huruf besar.">
                    <input id="isian-kode" name="kode" type="text" maxlength="20" autocomplete="off" spellcheck="false" value="{{ old('kode') }}" class="kontrol w-full uppercase sm:w-64"
                           aria-describedby="isian-kode-petunjuk @error('kode') isian-kode-galat @enderror" @error('kode') aria-invalid="true" @enderror>
                </x-dasbor.field>
                @include('admin.promo._isian', ['promo' => null])
                <button type="submit" class="tombol">Buat kode</button>
            </form>
        </x-dasbor.panel>
    </div>
</x-dasbor.layout>
