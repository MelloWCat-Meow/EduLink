{{-- Mode QA only: tells testers this is not production. Renders nothing otherwise. --}}
@if (\App\Support\ModeQa::aktif())
    <p role="note" class="relative z-30 bg-pensil px-4 py-1.5 text-center text-[0.8125rem] font-bold text-white print:hidden">
        <span class="mr-1.5 rounded-sm bg-stabilo px-1.5 py-px text-pensil">QA</span>
        Lingkungan uji QA, bukan production.
        <a href="{{ route('qa.panel') }}" class="ml-1 underline underline-offset-2">Buka panel QA</a>
    </p>
@endif
