@props(['pesanan'])

@use('App\Support\Format')

{{-- Normal price, promo discount and the amount to pay, the same on every page. --}}
<dl {{ $attributes->class('space-y-1') }}>
    <div class="flex items-baseline justify-between gap-4 text-[0.9375rem]">
        <dt>Harga normal</dt>
        <dd class="angka">{{ Format::rupiah($pesanan->total_biaya) }}</dd>
    </div>
    <div class="flex items-baseline justify-between gap-4 text-[0.9375rem]">
        <dt>Potongan promo{{ $pesanan->promo ? ' '.$pesanan->promo->kode : '' }}</dt>
        <dd class="angka">−{{ Format::rupiah($pesanan->potongan) }}</dd>
    </div>
    <div class="flex items-baseline justify-between gap-4 pt-1">
        <dt class="font-bold">Total dibayar</dt>
        <dd class="angka font-display text-[1.6rem] font-extrabold">{{ Format::rupiah($pesanan->totalDibayar()) }}</dd>
    </div>
</dl>
