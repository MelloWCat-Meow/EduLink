@props(['pesanan'])

@use('App\Enums\StatusPesanan')
@use('App\Enums\StatusKonfirmasiSesi')
@use('App\Enums\StatusJadwalUlang')

{{--
    Mode QA time machine for one order. Each button only moves a time into
    the past; the app's own services then change the status. Renders nothing
    outside Mode QA. Expects sesi (with permintaanJadwalUlang) loaded.
--}}
@if (\App\Support\ModeQa::aktif())
    @php
        $pesanan->sesi->loadMissing('permintaanJadwalUlang');
        $belumDicatat = $pesanan->status === StatusPesanan::Dibayar
            ? $pesanan->sesi->whereNull('kehadiran')->whereNull('id_pengembalian')->sortBy('waktu')
            : collect();
        $menungguKonfirmasi = $pesanan->sesi->where('status_konfirmasi', StatusKonfirmasiSesi::MenungguKonfirmasi);
        $jadwalUlang = $pesanan->sesi->flatMap(fn ($sesi) => $sesi->permintaanJadwalUlang->where('status', StatusJadwalUlang::Menunggu));
    @endphp

    <section aria-labelledby="qa-mesin-waktu" class="border-2 border-dashed border-pensil/40 bg-sticky px-5 py-4 print:hidden">
        <h2 id="qa-mesin-waktu" class="font-display text-[1.1rem] font-extrabold">Alat QA: mesin waktu</h2>
        <p class="mt-1 text-[0.875rem] text-pensil-muda">Hanya menggeser waktu. Perubahan status tetap dilakukan aturan aplikasi dan dicatat di linimasa.</p>

        <div class="mt-3 flex flex-wrap gap-2">
            @if ($pesanan->status->holdsSlot() && $pesanan->ditahan_hingga)
                <form method="post" action="{{ route('qa.pesanan.lewatkan-batas', $pesanan) }}">
                    @csrf
                    <button type="submit" class="tombol-garis min-h-10">Lewatkan batas 24 jam</button>
                </form>
            @endif

            @if ($belumDicatat->isNotEmpty())
                <form method="post" action="{{ route('qa.sesi.majukan', $belumDicatat->first()) }}">
                    @csrf
                    <button type="submit" class="tombol-garis min-h-10">Majukan sesi {{ $belumDicatat->first()->id_sesi }} ke sekarang</button>
                </form>
                <form method="post" action="{{ route('qa.pesanan.majukan-sesi', $pesanan) }}">
                    @csrf
                    <button type="submit" class="tombol-garis min-h-10">Majukan semua sesi ({{ $belumDicatat->count() }})</button>
                </form>
            @endif

            @foreach ($menungguKonfirmasi as $sesi)
                <form method="post" action="{{ route('qa.sesi.lewatkan-konfirmasi', $sesi) }}">
                    @csrf
                    <button type="submit" class="tombol-garis min-h-10">Anggap {{ $sesi->id_sesi }} dicatat &gt;48 jam lalu</button>
                </form>
            @endforeach

            @foreach ($jadwalUlang as $permintaan)
                <form method="post" action="{{ route('qa.jadwal-ulang.lewatkan-batas', $permintaan) }}">
                    @csrf
                    <button type="submit" class="tombol-garis min-h-10">Lewatkan batas jadwal ulang sesi {{ $permintaan->id_sesi }}</button>
                </form>
            @endforeach

            <form method="post" action="{{ route('qa.tugas') }}">
                @csrf
                <button type="submit" class="tombol-garis min-h-10">Jalankan tugas terjadwal</button>
            </form>
            <a href="{{ route('qa.panel') }}" class="tautan self-center">Panel QA</a>
        </div>

        @if (session('hasil_tugas'))
            <ul class="mt-3 space-y-0.5 text-[0.875rem]">
                @foreach (session('hasil_tugas') as $perintah => $hasil)
                    <li><code>{{ $perintah }}</code>: {{ $hasil }}</li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
