@use('App\Support\Format')

<x-dasbor.layout title="Konfirmasi pembayaran">
    <x-dasbor.judul title="Konfirmasi pembayaran" :note="$pembayaran->id_pembayaran.' untuk pesanan '.$pesanan->id_pesanan" />

    <x-dasbor.panel heading="Rincian pembayaran" class="max-w-2xl">
        <p role="note" class="mb-5 border-2 border-dashed border-cap px-4 py-3 font-bold text-cap">
            Simulasi pembayaran - tidak ada uang asli. EduLink versi Beta belum tersambung ke payment gateway, jadi pembayaran dikonfirmasi di halaman ini.
        </p>

        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
            <div><dt class="text-[0.875rem] text-pensil-muda">Nomor pesanan</dt><dd class="font-bold">{{ $pesanan->id_pesanan }}</dd></div>
            <div><dt class="text-[0.875rem] text-pensil-muda">Tutor</dt><dd class="font-bold">{{ $pesanan->tutor->nama }}</dd></div>
            <div><dt class="text-[0.875rem] text-pensil-muda">Anak dan mapel</dt><dd class="font-bold">{{ $pesanan->siswa->nama }}, {{ $pesanan->mapel->label() }}</dd></div>
            <div><dt class="text-[0.875rem] text-pensil-muda">Jumlah sesi</dt><dd class="font-bold">{{ $pesanan->jumlah_pertemuan }} pertemuan × {{ $pesanan->durasi }} menit</dd></div>
            <div><dt class="text-[0.875rem] text-pensil-muda">Cara bayar</dt><dd class="font-bold">{{ $pembayaran->metode->label() }}</dd></div>
            <div><dt class="text-[0.875rem] text-pensil-muda">Batas bayar</dt><dd class="font-bold">{{ Format::waktu($pesanan->ditahan_hingga, true) }}</dd></div>
        </dl>

        <div class="mt-5 border-t-2 border-dashed border-pensil/25 pt-4">
            <p class="flex items-baseline justify-between gap-4 text-[0.9375rem]">
                <span>Harga normal ({{ Format::rupiah($pesanan->tarif_per_jam) }} per jam)</span>
                <span class="angka">{{ Format::rupiah($pesanan->total_biaya) }}</span>
            </p>
            @if ($pesanan->punyaPotongan())
                <p class="mt-1 flex items-baseline justify-between gap-4 text-[0.9375rem]">
                    <span>Potongan promo {{ $pesanan->promo?->kode }}</span>
                    <span class="angka">−{{ Format::rupiah($pesanan->potongan) }}</span>
                </p>
            @endif
            <p class="mt-1 flex items-baseline justify-between gap-4 text-[0.9375rem]">
                <span>Biaya layanan</span>
                <span>Tidak ada</span>
            </p>
            <p class="mt-2 flex items-baseline justify-between gap-4">
                <span class="font-bold">Total dibayar</span>
                <span class="angka font-display text-[1.8rem] font-extrabold"><span class="stabilo">{{ Format::rupiah($pembayaran->jumlah) }}</span></span>
            </p>
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-4">
            <form method="post" action="{{ route('pembayaran.konfirmasi.store', $pembayaran) }}">
                @csrf
                <input type="hidden" name="hasil" value="berhasil">
                <button type="submit" class="tombol">Konfirmasi pembayaran</button>
            </form>
            <form method="post" action="{{ route('pembayaran.konfirmasi.store', $pembayaran) }}">
                @csrf
                <input type="hidden" name="hasil" value="gagal">
                <button type="submit" class="tombol-garis tombol-bahaya">Gagalkan pembayaran</button>
            </form>
            <a href="{{ route('pesanan.show', $pesanan) }}" class="tautan">Batal, kembali ke pesanan</a>
        </div>

        <p class="mt-4 text-[0.875rem] text-pensil-muda">"Gagalkan pembayaran" meniru pembayaran yang ditolak bank. Pesanan tetap menunggu pembayaran sampai batas waktu.</p>

        @if (\App\Support\ModeQa::aktif())
            <div class="mt-6 border-2 border-dashed border-pensil/40 bg-sticky px-4 py-3 print:hidden">
                <p class="font-bold">Alat QA: pembayaran</p>
                <p class="text-[0.875rem] text-pensil-muda">Kegagalan bank: pakai "Gagalkan pembayaran" di atas. Pembayaran terlambat: batas waktu dilewatkan lalu pembayaran berhasil dikirim, dan aturan aplikasi akan menolaknya.</p>
                <form method="post" action="{{ route('qa.pembayaran.terlambat', $pembayaran) }}" class="mt-2">
                    @csrf
                    <button type="submit" class="tombol-garis min-h-10">Simulasikan pembayaran terlambat</button>
                </form>
            </div>
        @endif
    </x-dasbor.panel>
</x-dasbor.layout>
