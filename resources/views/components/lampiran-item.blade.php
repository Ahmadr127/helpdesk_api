{{--
    SATU-SATUNYA komponen tampilan lampiran di seluruh aplikasi.

    Bentuk: baris horizontal compact (ikon kiri · nama file tengah · badge tipe kanan),
    mengikuti tampilan lampiran pada Riwayat Percakapan. Kategori yang punya tampilan
    khusus hanya: PDF, Gambar, dan Excel (.xls/.xlsx/.csv). Kategori lain memakai
    palet netral (tanpa styling khusus).

    Perilaku klik (memakai mekanisme yang sudah ada, tanpa route/permission baru):
    - Gambar → lightbox halaman bila ada (`openTicketPhoto` / `openImageModal`),
               kalau tidak ada → buka tab baru.
    - PDF    → buka tab baru (preview PDF bawaan browser).
    - Excel  → unduh file (atribut `download`).
    - Lainnya→ buka tab baru.

    Parameter (@include):
    - $lampiran (wajib) App\Models\PengajuanLampiran ATAU string path storage.
    - $name     (opsional) nama file tampilan (wajib bila $lampiran berupa string path).
    - $mime     (opsional) MIME type (dipakai saat $lampiran berupa string path).
    - $url      (opsional) URL override; default dari model / Storage::url(path).
--}}
@php
    $lampiran = $lampiran ?? null;
    $name = $name ?? null;
    $mime = $mime ?? null;
    $url = $url ?? null;

    $item = null;
    if ($lampiran instanceof \App\Models\PengajuanLampiran) {
        $item = $lampiran;
    } elseif (is_string($lampiran) && $lampiran !== '') {
        $item = new \App\Models\PengajuanLampiran([
            'path' => $lampiran,
            'original_name' => $name,
            'mime' => $mime,
        ]);
    }

    $path = $item?->path;
    $displayName = $name ?: ($item?->display_name ?? 'Lampiran');
    $href = $url ?: ($path ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : null);

    $category = $item?->category() ?? \App\Models\PengajuanLampiran::CATEGORY_OTHER;
    $typeLabel = $item?->typeLabel() ?? 'Dokumen';

    // Palet per kategori: baris (bg/border/teks), ikon, dan badge.
    $palette = match ($category) {
        \App\Models\PengajuanLampiran::CATEGORY_PDF => [
            'row' => 'border-red-100 bg-red-50 text-red-700 hover:bg-red-100',
            'icon' => 'text-red-600',
            'badge' => 'bg-red-100 text-red-700',
        ],
        \App\Models\PengajuanLampiran::CATEGORY_IMAGE => [
            'row' => 'border-blue-100 bg-blue-50 text-blue-700 hover:bg-blue-100',
            'icon' => 'text-blue-600',
            'badge' => 'bg-blue-100 text-blue-700',
        ],
        \App\Models\PengajuanLampiran::CATEGORY_EXCEL => [
            'row' => 'border-green-100 bg-green-50 text-green-700 hover:bg-green-100',
            'icon' => 'text-green-600',
            'badge' => 'bg-green-100 text-green-700',
        ],
        default => [
            'row' => 'border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100',
            'icon' => 'text-gray-500',
            'badge' => 'bg-gray-200 text-gray-600',
        ],
    };

    $isImage = $category === \App\Models\PengajuanLampiran::CATEGORY_IMAGE;
    $isExcel = $category === \App\Models\PengajuanLampiran::CATEGORY_EXCEL;
@endphp
@if($item && $href)
    <a href="{{ $href }}"
        title="{{ $displayName }}"
        @if($isImage)
            target="_blank" rel="noopener"
            onclick="var u=this.getAttribute('href');if(typeof openTicketPhoto==='function'){openTicketPhoto(event,u);return false;}if(typeof openImageModal==='function'){event.preventDefault();openImageModal(u);return false;}return true;"
        @elseif($isExcel)
            download="{{ $displayName }}"
        @else
            target="_blank" rel="noopener"
        @endif
        class="flex min-w-0 max-w-full items-center gap-2 rounded-lg border px-3 py-2 text-xs font-medium transition-colors {{ $palette['row'] }}">
        <svg class="h-4 w-4 flex-shrink-0 {{ $palette['icon'] }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            @switch($category)
                @case(\App\Models\PengajuanLampiran::CATEGORY_IMAGE)
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    @break
                @case(\App\Models\PengajuanLampiran::CATEGORY_EXCEL)
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M9 3h6a2 2 0 012 2v14a2 2 0 01-2 2H9a2 2 0 01-2-2V5a2 2 0 012-2z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 3v18M15 3v18M7 9h10M7 15h10" />
                    @break
                @case(\App\Models\PengajuanLampiran::CATEGORY_PDF)
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 13h6m-6 4h4" />
                    @break
                @default
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
            @endswitch
        </svg>
        <span class="min-w-0 flex-1 truncate">{{ $displayName }}</span>
        <span class="flex-shrink-0 whitespace-nowrap rounded px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide {{ $palette['badge'] }}">{{ $typeLabel }}</span>
    </a>
@endif
