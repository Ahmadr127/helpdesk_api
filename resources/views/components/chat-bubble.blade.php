{{-- Reusable bubble chat untuk riwayat percakapan tiket.
    Dipakai oleh: admin/tickets/show, user/ticket/show, myticket detail-body (via conversation-history).

    Parameter (@include):
    - $align: 'right' (admin) | 'left' (pengaju). Default 'left'.
    - $role: 'admin' | 'pengaju'. Default 'pengaju'.
    - $senderName: nama pengirim. Default ''.
    - $message: isi pesan teks. Default ''.
    - $photo: path storage foto (mis. 'ticket-replies/xxx.jpg') atau null. Default null.
    - $timestamp: string datetime. Default null.
    - $action: null | 'confirm' | 'reject' (badge status khusus pesan pengaju). Default null.
    - $status: label status pengajuan pada saat bubble terbentuk (mis. 'Dalam Proses'). Default null.
    - $statusKey: raw status key (untuk warna badge), mis. 'open'|'in_progress'|'ditutup'|'confirmed'|'rejected'. Default null.
--}}
@php
    $align = $align ?? 'left';
    $role = $role ?? 'pengaju';
    $senderName = $senderName ?? '';
    $message = $message ?? '';
    $photo = $photo ?? null;
    $timestamp = $timestamp ?? null;
    $action = $action ?? null;
    $status = $status ?? null;
    $statusKey = $statusKey ?? null;
    $isRight = $align === 'right';
    $formattedTime = $timestamp ? \Carbon\Carbon::parse($timestamp)->format('d M Y H:i') : '';
@endphp
@once
<style>
    .cbubble-row { display: flex; width: 100%; }
    .cbubble-row--right { justify-content: flex-end; }
    .cbubble-row--left { justify-content: flex-start; }
    .cbubble {
        width: fit-content;
        max-width: min(75%, 32rem);
        min-width: 0;
        border-radius: 1rem;
        padding: 0.75rem;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .cbubble--admin {
        background-color: #3b82f6;
        color: #ffffff;
        border-bottom-right-radius: 0.375rem;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
    }
    .cbubble--user {
        background-color: #ffffff;
        color: #1f2937;
        border: 1px solid #e5e7eb;
        border-bottom-left-radius: 0.375rem;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
    }
    .cbubble__meta {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 0.25rem;
        min-width: 0;
        flex-wrap: wrap;
    }
    .cbubble-row--right .cbubble__meta { justify-content: flex-end; }
    .cbubble__name {
        font-size: 0.75rem;
        font-weight: 600;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .cbubble--admin .cbubble__name { color: #ffffff; }
    .cbubble--user .cbubble__name { color: #1f2937; }
    .cbubble__badge {
        font-size: 10px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.125rem 0.5rem;
        border-radius: 9999px;
        white-space: nowrap;
    }
    .cbubble-row--right .cbubble__badge--admin { background-color: rgba(255, 255, 255, 0.25); color: #ffffff; }
    .cbubble-row--left .cbubble__badge--pengaju { background-color: #dcfce7; color: #15803d; }

    /* Pill status saat bubble terbentuk */
    .cbubble__statuskey {
        font-size: 9px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.125rem 0.5rem;
        border-radius: 9999px;
        white-space: nowrap;
    }
    .cbubble__statuskey--open { background-color: #dbeafe; color: #1e40af; }
    .cbubble__statuskey--in_progress { background-color: #fef3c7; color: #92400e; }
    .cbubble__statuskey--ditutup { background-color: #ede9fe; color: #5b21b6; }
    .cbubble__statuskey--confirmed { background-color: #dcfce7; color: #166534; }
    .cbubble__statuskey--rejected { background-color: #fee2e2; color: #991b1b; }
    .cbubble__statuskey--default { background-color: #f3f4f6; color: #374151; }
    .cbubble-row--right .cbubble__statuskey--open,
    .cbubble-row--right .cbubble__statuskey--in_progress,
    .cbubble-row--right .cbubble__statuskey--ditutup,
    .cbubble-row--right .cbubble__statuskey--confirmed,
    .cbubble-row--right .cbubble__statuskey--rejected,
    .cbubble-row--right .cbubble__statuskey--default {
        background-color: rgba(255, 255, 255, 0.25);
        color: #ffffff;
    }
    .cbubble__text {
        font-size: 0.875rem;
        line-height: 1.5;
        white-space: pre-line;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .cbubble--admin .cbubble__text { color: #ffffff; }
    .cbubble__status {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        font-size: 0.75rem;
        font-weight: 500;
        padding: 0.125rem 0.625rem;
        border-radius: 9999px;
        margin-bottom: 0.25rem;
        max-width: 100%;
    }
    .cbubble__status--confirm { background-color: #dcfce7; color: #166534; }
    .cbubble__status--reject { background-color: #fee2e2; color: #991b1b; }
    .cbubble__status svg { width: 0.75rem; height: 0.75rem; flex-shrink: 0; }
    .cbubble__attach { margin-top: 0.5rem; min-width: 0; max-width: 100%; }
    .cbubble__attach a { max-width: 100%; }
    .cbubble__attach img {
        display: block;
        max-width: 100%;
        width: auto;
        max-height: 14rem;
        object-fit: contain;
        border-radius: 0.5rem;
    }
    .cbubble--admin .cbubble__attach img { border: 1px solid rgba(255, 255, 255, 0.4); margin-left: auto; }
    .cbubble--user .cbubble__attach img { border: 1px solid #e5e7eb; }
    .cbubble__attach img:hover { opacity: 0.9; }
    .cbubble__time { font-size: 10px; margin-top: 0.25rem; overflow-wrap: anywhere; }
    .cbubble-row--right .cbubble__time { text-align: right; color: #dbeafe; }
    .cbubble-row--left .cbubble__time { color: #9ca3af; }
    @media (max-width: 1024px) {
        .cbubble { max-width: 85%; }
    }
    @media (max-width: 640px) {
        .cbubble { max-width: 92%; }
        .cbubble__attach img { max-height: 10rem; }
    }
</style>
@endonce
<div class="cbubble-row {{ $isRight ? 'cbubble-row--right' : 'cbubble-row--left' }}">
    <div class="cbubble {{ $role === 'admin' ? 'cbubble--admin' : 'cbubble--user' }}">
        <div class="cbubble__meta">
            @if($role === 'admin')
                <span class="cbubble__badge cbubble__badge--admin">Admin</span>
                <span class="cbubble__name">{{ $senderName }}</span>
            @else
                <span class="cbubble__name">{{ $senderName }}</span>
                <span class="cbubble__badge cbubble__badge--pengaju">Pengaju</span>
            @endif
            @if($status)
                <span class="cbubble__statuskey cbubble__statuskey--{{ $statusKey ?? 'default' }}">{{ $status }}</span>
            @endif
        </div>
        @if($role !== 'admin' && $action === 'confirm')
            <div>
                <span class="cbubble__status cbubble__status--confirm">
                    <svg fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                    Dikonfirmasi selesai
                </span>
            </div>
        @elseif($role !== 'admin' && $action === 'reject')
            <div>
                <span class="cbubble__status cbubble__status--reject">
                    <svg fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path></svg>
                    Masih ada masalah
                </span>
            </div>
        @endif
        @if($message !== '' && $message !== null)
            <p class="cbubble__text">{{ $message }}</p>
        @endif
        @if(!empty($photo))
            @php
                $photoExt = strtolower(pathinfo((string) $photo, PATHINFO_EXTENSION));
                $isSpreadsheet = in_array($photoExt, ['xls', 'xlsx'], true);
                $isDocument = $isSpreadsheet || $photoExt === 'pdf';
                $docLabel = $isSpreadsheet ? 'Excel' : 'PDF';
            @endphp
            <div class="cbubble__attach">
                @if($isDocument)
                    @php $docName = \Illuminate\Support\Str::limit(basename((string) $photo), 20); @endphp
                    <a href="{{ asset('storage/' . $photo) }}" target="_blank" rel="noopener" title="{{ basename((string) $photo) }}"
                        class="inline-flex max-w-full items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-medium {{ $role === 'admin' ? 'bg-white/20 text-white hover:bg-white/30' : ($isSpreadsheet ? 'bg-green-50 text-green-700 hover:bg-green-100' : 'bg-red-50 text-red-700 hover:bg-red-100') }}">
                        <svg class="h-4 w-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 13h6m-6 4h4" />
                        </svg>
                        <span class="min-w-0 truncate">{{ $docName }}</span>
                        <span class="flex-shrink-0 text-[9px] font-bold uppercase opacity-70">{{ $docLabel }}</span>
                    </a>
                @else
                    <a href="{{ asset('storage/' . $photo) }}" target="_blank" class="block">
                        <img src="{{ asset('storage/' . $photo) }}" alt="Lampiran percakapan" loading="lazy">
                    </a>
                @endif
            </div>
        @endif
        @if($formattedTime !== '')
            <div class="cbubble__time">{{ $formattedTime }}</div>
        @endif
    </div>
</div>
