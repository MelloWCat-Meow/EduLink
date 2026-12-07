{{-- Fields shared by "buat kode" and "ubah kode". $promo is null when creating. --}}
@php($nilai = fn (string $nama, mixed $bawaan = null) => old($nama, $promo?->{$nama} instanceof \Carbon\CarbonInterface ? $promo->{$nama}->toDateString() : ($promo?->{$nama} ?? $bawaan)))

<div class="grid gap-5 sm:grid-cols-2">
    <x-dasbor.field name="persentase" label="Potongan (%)" :hint="'1 sampai '.\App\Http\Requests\Admin\KodePromoRequest::PERSEN_MAKS.', dari harga normal. Ditanggung platform.'">
        <input id="isian-persentase" name="persentase" type="number" step="0.01" min="1" max="{{ \App\Http\Requests\Admin\KodePromoRequest::PERSEN_MAKS }}" inputmode="decimal"
               value="{{ $nilai('persentase', 10) !== null ? rtrim(rtrim((string) $nilai('persentase', 10), '0'), '.') : '' }}" class="kontrol w-32"
               aria-describedby="isian-persentase-petunjuk @error('persentase') isian-persentase-galat @enderror" @error('persentase') aria-invalid="true" @enderror>
    </x-dasbor.field>

    <x-dasbor.field name="kuota" label="Kuota (jumlah pesanan)" hint="Kosongkan untuk tanpa batas. Pesanan yang batal sebelum dibayar tidak dihitung.">
        <input id="isian-kuota" name="kuota" type="number" min="1" inputmode="numeric" value="{{ $nilai('kuota') }}" class="kontrol w-32"
               aria-describedby="isian-kuota-petunjuk @error('kuota') isian-kuota-galat @enderror" @error('kuota') aria-invalid="true" @enderror>
    </x-dasbor.field>

    <x-dasbor.field name="berlaku_dari" label="Berlaku mulai">
        <input id="isian-berlaku_dari" name="berlaku_dari" type="date" value="{{ $nilai('berlaku_dari', now()->toDateString()) }}" class="kontrol"
               @error('berlaku_dari') aria-invalid="true" aria-describedby="isian-berlaku_dari-galat" @enderror>
    </x-dasbor.field>

    <x-dasbor.field name="berlaku_sampai" label="Berlaku sampai" hint="Termasuk tanggal ini.">
        <input id="isian-berlaku_sampai" name="berlaku_sampai" type="date" value="{{ $nilai('berlaku_sampai', now()->addYear()->endOfYear()->toDateString()) }}" class="kontrol"
               aria-describedby="isian-berlaku_sampai-petunjuk @error('berlaku_sampai') isian-berlaku_sampai-galat @enderror" @error('berlaku_sampai') aria-invalid="true" @enderror>
    </x-dasbor.field>
</div>
