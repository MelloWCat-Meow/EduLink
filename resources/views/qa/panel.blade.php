@use('App\Support\Format')
@use('App\Enums\Peran')

<x-layouts.app title="Panel QA">
    <main id="konten" class="halaman py-8">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-[2rem] leading-tight font-extrabold">Panel QA</h1>
                <p class="text-pensil-muda">Alat bantu pengujian alur. Hanya ada saat <code>EDULINK_QA=true</code> dan bukan production.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                @auth
                    <span class="self-center text-[0.9375rem]">Masuk sebagai <strong>{{ auth()->user()->nama }}</strong></span>
                    <a href="{{ route(auth()->user()->peran->homeRoute()) }}" class="tombol-garis">Ke dasbor</a>
                    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="tombol-garis">Keluar</button></form>
                @endauth
                <a href="{{ route('landing') }}" class="tombol-garis">Landing page</a>
            </div>
        </div>

        <x-dasbor.flash />
        @if ($errors->any())
            <p role="alert" class="mb-6 border-l-4 border-cap bg-jambu/60 px-4 py-3 font-bold">{{ $errors->first() }}</p>
        @endif

        <p role="note" class="mb-8 border-2 border-dashed border-cap px-4 py-3 text-[0.9375rem]">
            <strong>Perhatian:</strong> siapa pun yang membuka alamat ini bisa masuk sebagai akun mana pun tanpa kata sandi.
            Bagikan alamat ngrok hanya kepada penguji, dan matikan tunnel setelah selesai.
        </p>

        <div class="grid grid-cols-[minmax(0,1fr)] gap-8 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] xl:items-start">
            <div class="space-y-8">
                <x-dasbor.panel heading="Ganti akun cepat">
                    <p class="mb-3 text-[0.9375rem]">Kata sandi akun contoh:
                        @foreach ($kataSandi as $peran => $sandi)
                            {{ $peran }} <code class="font-bold">{{ $sandi }}</code>@if (! $loop->last), @endif
                        @endforeach
                        . Akun yang Anda daftarkan sendiri memakai kata sandi yang Anda buat.
                    </p>
                    @foreach ($daftarAkun as $peran => $akunPeran)
                        <h3 class="mt-5 font-bold">{{ $peranLabel[$peran] ?? $peran }} ({{ $akunPeran->count() }})</h3>
                        <div class="mt-2 overflow-x-auto">
                            <table class="tabel">
                                <thead><tr><th scope="col">Nama</th><th scope="col">Email</th><th scope="col">Keadaan</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                                <tbody>
                                    @foreach ($akunPeran as $akun)
                                        <tr>
                                            <td class="font-bold">{{ $akun->nama }}</td>
                                            <td class="break-all">{{ $akun->kontak }}</td>
                                            <td class="text-[0.875rem]">
                                                @if ($akun->tutor)
                                                    {{ $akun->tutor->status_verifikasi->label() }}, {{ $akun->tutor->status->label() }}
                                                @elseif ($akun->peran === Peran::Ortu)
                                                    {{ $akun->siswa_count }} anak
                                                @endif
                                                @unless ($akun->aktif)
                                                    <x-dasbor.label tone="buruk">Nonaktif</x-dasbor.label>
                                                @endunless
                                            </td>
                                            <td>
                                                <form method="post" action="{{ route('qa.masuk', $akun) }}">
                                                    @csrf
                                                    <button type="submit" class="tombol-garis min-h-10 whitespace-nowrap">Masuk<span class="sr-only"> sebagai {{ $akun->nama }}</span></button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </x-dasbor.panel>

                <x-dasbor.panel heading="Pesanan yang sedang berjalan">
                    @if ($pesananBerjalan->isEmpty())
                        <x-dasbor.kosong message="Tidak ada pesanan yang menunggu tutor, menunggu pembayaran, atau sedang dibayar." />
                    @else
                        <div class="overflow-x-auto">
                            <table class="tabel">
                                <thead><tr><th scope="col">Pesanan</th><th scope="col">Orang tua / tutor</th><th scope="col">Status</th><th scope="col">Mesin waktu</th></tr></thead>
                                <tbody>
                                    @foreach ($pesananBerjalan as $pesanan)
                                        <tr>
                                            <td class="angka">{{ $pesanan->id_pesanan }}@if ($pesanan->promo)<span class="block text-[0.8125rem] text-pensil-muda">promo {{ $pesanan->promo->kode }}</span>@endif</td>
                                            <td>{{ $pesanan->siswa->wali->nama }}<span class="block text-[0.8125rem] text-pensil-muda">{{ $pesanan->tutor->nama }}</span></td>
                                            <td><x-dasbor.status :status="$pesanan->status" /></td>
                                            <td>
                                                <div class="flex flex-wrap gap-2">
                                                    @if ($pesanan->status->holdsSlot())
                                                        @auth
                                                            <form method="post" action="{{ route('qa.pesanan.lewatkan-batas', $pesanan) }}">@csrf<button type="submit" class="tombol-garis min-h-10">Lewatkan 24 jam</button></form>
                                                        @endauth
                                                    @elseif ($pesanan->sesi_belum_dicatat > 0)
                                                        @auth
                                                            <form method="post" action="{{ route('qa.pesanan.majukan-sesi', $pesanan) }}">@csrf<button type="submit" class="tombol-garis min-h-10">Majukan {{ $pesanan->sesi_belum_dicatat }} sesi</button></form>
                                                        @endauth
                                                    @endif
                                                    @guest<span class="text-[0.875rem] text-pensil-muda">Masuk dulu untuk memakai mesin waktu.</span>@endguest
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-dasbor.panel>

                <x-dasbor.panel heading="Sesi menunggu konfirmasi orang tua">
                    @if ($sesiMenunggu->isEmpty())
                        <x-dasbor.kosong message="Tidak ada sesi yang menunggu konfirmasi." />
                    @else
                        <ul class="divide-y divide-pensil/12">
                            @foreach ($sesiMenunggu as $sesi)
                                <li class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                                    <span><span class="angka font-bold">{{ $sesi->id_sesi }}</span> · {{ $sesi->pesanan->siswa->wali->nama }} dengan {{ $sesi->pesanan->tutor->nama }} · dicatat {{ Format::waktu($sesi->dicatat_pada) }}</span>
                                    @auth
                                        <form method="post" action="{{ route('qa.sesi.lewatkan-konfirmasi', $sesi) }}">@csrf<button type="submit" class="tombol-garis min-h-10">Anggap dicatat &gt;48 jam lalu</button></form>
                                    @endauth
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-dasbor.panel>

                <x-dasbor.panel heading="Pengajuan jadwal ulang yang belum dijawab">
                    @if ($jadwalUlang->isEmpty())
                        <x-dasbor.kosong message="Tidak ada pengajuan jadwal ulang yang menunggu." />
                    @else
                        <ul class="divide-y divide-pensil/12">
                            @foreach ($jadwalUlang as $permintaan)
                                <li class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                                    <span>Sesi <span class="angka font-bold">{{ $permintaan->id_sesi }}</span> ({{ $permintaan->sesi->pesanan->tutor->nama }}): {{ Format::waktu($permintaan->waktu_lama) }} → {{ Format::waktu($permintaan->waktu_baru) }}</span>
                                    @auth
                                        <form method="post" action="{{ route('qa.jadwal-ulang.lewatkan-batas', $permintaan) }}">@csrf<button type="submit" class="tombol-garis min-h-10">Lewatkan batas</button></form>
                                    @endauth
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-dasbor.panel>
            </div>

            <div class="space-y-8">
                <x-dasbor.panel heading="Tugas terjadwal">
                    <p class="text-[0.9375rem]">Menjalankan lepas-penahanan, jadwal-ulang-kedaluwarsa, konfirmasi-otomatis, dan pengingat-sesi sekarang.</p>
                    <form method="post" action="{{ route('qa.tugas') }}" class="mt-3">@csrf<button type="submit" class="tombol">Jalankan tugas terjadwal sekarang</button></form>
                    @if (session('hasil_tugas'))
                        <ul class="mt-3 space-y-1 text-[0.875rem]">
                            @foreach (session('hasil_tugas') as $perintah => $hasil)
                                <li><code>{{ $perintah }}</code>: {{ $hasil }}</li>
                            @endforeach
                        </ul>
                    @endif
                </x-dasbor.panel>

                <x-dasbor.panel heading="Tautan dari email terbaru">
                    @if ($tautan === [])
                        <x-dasbor.kosong message="Belum ada tautan aktivasi atau atur ulang kata sandi yang terkirim sejak cache dikosongkan." />
                    @else
                        <ul class="space-y-3">
                            @foreach ($tautan as $satu)
                                <li class="text-[0.9375rem]">
                                    <span class="font-bold">{{ $satu['jenis'] }}</span> untuk {{ $satu['kepada'] }}, {{ Format::waktu(\Illuminate\Support\Carbon::parse($satu['waktu'])) }}
                                    <a href="{{ $satu['url'] }}" class="tautan block break-all">{{ $satu['url'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-3 text-[0.8125rem] text-pensil-muda">Tautan aktivasi ditandatangani untuk APP_URL. Kalau alamat ngrok berubah, minta tautan baru.</p>
                    @endif
                </x-dasbor.panel>

                <x-dasbor.panel heading="Data uji">
                    <form method="post" action="{{ route('qa.siapkan-data') }}">
                        @csrf
                        <button type="submit" class="tombol-garis">Tambahkan data QA</button>
                        <p class="mt-1 text-[0.875rem] text-pensil-muda">Kode promo dalam berbagai keadaan, tutor ditolak, pesanan dibatalkan admin. Aman ditekan berulang.</p>
                    </form>

                    <form method="post" action="{{ route('qa.atur-ulang') }}" class="mt-6 border-t-2 border-dashed border-pensil/25 pt-4">
                        @csrf
                        <p class="font-bold">Atur ulang data</p>
                        <p class="text-[0.875rem] text-pensil-muda">Sama dengan <code>php artisan edulink:atur-ulang-data</code>: semua data di database QA dihapus lalu diisi ulang data contoh dan data QA, relatif terhadap hari ini. Semua penguji ikut keluar.</p>
                        <label class="mt-3 flex items-start gap-2 text-[0.9375rem]">
                            <input type="checkbox" name="yakin" value="1" class="mt-1 size-4 accent-tinta" required>
                            Saya mengerti semua data akan dihapus.
                        </label>
                        <button type="submit" class="tombol-garis tombol-bahaya mt-3">Atur ulang data</button>
                    </form>
                </x-dasbor.panel>
            </div>
        </div>
    </main>
</x-layouts.app>
