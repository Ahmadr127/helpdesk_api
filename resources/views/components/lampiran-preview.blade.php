{{--
    Preview satu lampiran pengajuan.
    Gambar (jpg/jpeg/png/gif/webp) → thumbnail, dokumen (PDF / Excel) → kartu tautan.

    Parameter (@include):
    - $lampiran  (wajib) App\Models\PengajuanLampiran
    - $imgClass  (opsional) class untuk <img>, default 'w-full h-14 object-cover rounded'
    - $cardClass (opsional) class untuk kartu non-gambar
--}}
@php
    $lampiran = $lampiran ?? null;
    $imgClass = $imgClass ?? 'w-full h-14 object-cover rounded';
    $cardClass = $cardClass ?? 'flex h-14 w-full items-center gap-2 rounded border border-red-100 bg-red-50 px-2 text-red-700 hover:bg-red-100';
    $url = $lampiran?->url;
    $name = $lampiran?->display_name ?? 'Lampiran';
    $shortName = \Illuminate\Support\Str::limit($name, 20);
    $isSpreadsheet = $lampiran?->isSpreadsheet() ?? false;
    $typeLabel = $lampiran?->typeLabel() ?? 'Lampiran';
@endphp
@if($lampiran && $url)
    @if($lampiran->isImage())
        <a href="{{ $url }}" target="_blank" class="block" title="{{ $name }}">
            <img src="{{ $url }}" alt="Lampiran {{ $name }}" class="{{ $imgClass }}" loading="lazy">
        </a>
    @else
        <a href="{{ $url }}" target="_blank"
            class="{{ $isSpreadsheet ? str_replace(['border-red-100', 'bg-red-50', 'text-red-700', 'hover:bg-red-100'], ['border-green-100', 'bg-green-50', 'text-green-700', 'hover:bg-green-100'], $cardClass) : $cardClass }}"
            title="{{ $name }}">
            @if($isSpreadsheet)
                <svg class="h-5 w-5 flex-shrink-0 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M9 3h6a2 2 0 012 2v14a2 2 0 01-2 2H9a2 2 0 01-2-2V5a2 2 0 012-2z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 3v18M15 3v18M7 9h10M7 15h10" />
                </svg>
            @else
                <svg class="h-5 w-5 flex-shrink-0 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 13h6m-6 4h4" />
                </svg>
            @endif
            <span class="min-w-0 flex-1 truncate text-[11px] font-medium leading-tight">{{ $shortName }}</span>
            <span class="flex-shrink-0 text-[9px] font-bold uppercase opacity-70">{{ $typeLabel }}</span>
        </a>
    @endif
@endif
