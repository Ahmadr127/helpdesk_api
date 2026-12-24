{{--
    Kartu tautan untuk lampiran dokumen non-gambar (PDF / Excel).
    Dipakai di halaman detail admin/user agar PDF dan Excel tampil seragam.

    Parameter (@include):
    - $lampiran   (wajib) App\Models\PengajuanLampiran
    - $size       (opsional) 'sm' | 'md' | 'lg' — default 'sm'
    - $limit      (opsional) batas karakter nama file, default 20
--}}
@php
    $lampiran = $lampiran ?? null;
    $size = $size ?? 'sm';
    $limit = $limit ?? 20;

    $isSheet = $lampiran?->isSpreadsheet() ?? false;
    $label = $lampiran?->typeLabel() ?? 'Dokumen';
    $name = $lampiran?->display_name ?? 'Lampiran';
    $shortName = \Illuminate\Support\Str::limit($name, $limit);

    $padding = match ($size) {
        'lg' => 'px-4 py-3 gap-2',
        'md' => 'px-3 py-2 gap-2',
        default => 'px-3 py-2 gap-2',
    };
    $iconSize = match ($size) {
        'lg' => 'h-6 w-6',
        default => 'h-5 w-5',
    };
    $textSize = match ($size) {
        'lg' => 'text-sm',
        default => 'text-xs',
    };
    $palette = $isSheet
        ? 'border-green-100 bg-green-50 text-green-700 hover:bg-green-100'
        : 'border-red-100 bg-red-50 text-red-700 hover:bg-red-100';
    $iconColor = $isSheet ? 'text-green-600' : 'text-red-600';
@endphp
@if($lampiran && $lampiran->url)
    <a href="{{ $lampiran->url }}" target="_blank" title="{{ $name }}"
        class="inline-flex max-w-[16rem] items-center {{ $padding }} rounded-lg border {{ $palette }}">
        <svg class="{{ $iconSize }} flex-shrink-0 {{ $iconColor }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            @if($isSheet)
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M9 3h6a2 2 0 012 2v14a2 2 0 01-2 2H9a2 2 0 01-2-2V5a2 2 0 012-2z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 3v18M15 3v18M7 9h10M7 15h10" />
            @else
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-6 4h4" />
            @endif
        </svg>
        <span class="min-w-0 truncate {{ $textSize }} font-medium">{{ $shortName }}</span>
        <span class="flex-shrink-0 text-[9px] font-bold uppercase opacity-70">{{ $label }}</span>
    </a>
@endif
