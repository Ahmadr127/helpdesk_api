{{-- Bubble chat satu riwayat order perbaikan: pengaju rata kanan (biru),
     admin rata kiri (putih + avatar inisial).
     Dipakai oleh: admin/order-perbaikan/show, user/administrasi-umum/order-perbaikan/show.

     Parameter (@include):
     - $history: OrderPerbaikanHistory (status, keterangan, follow_up, lampiran, lampirans, creator, created_at).
     - $isPengaju: bool.
--}}
@php
    $avatarBg = match($history->status) {
        'open' => 'bg-blue-500',
        'in_progress' => 'bg-amber-500',
        'ditutup' => 'bg-violet-500',
        'confirmed' => 'bg-emerald-500',
        'rejected' => 'bg-red-500',
        default => 'bg-slate-500'
    };
    $initial = mb_strtoupper(mb_substr($history->creator?->name ?? 'S', 0, 1));
    $bubbleText = $history->keterangan ?? $history->follow_up;
    $lampiran = $history->lampiran;
    $lampirans = $history->lampirans ?? collect();
@endphp
<div class="flex items-end gap-2 {{ $isPengaju ? 'justify-end' : 'justify-start' }}">
    @if(!$isPengaju)
    <div class="flex-shrink-0 w-8 h-8 rounded-full {{ $avatarBg }} flex items-center justify-center text-xs font-bold text-white" title="{{ $history->creator?->name ?? 'System' }}">
        {{ $initial }}
    </div>
    @endif
    <div class="max-w-[85%] px-3.5 py-2.5 shadow-sm border {{ $isPengaju ? 'bg-blue-100 border-blue-200 rounded-2xl rounded-br-sm' : 'bg-white border-gray-200 rounded-2xl rounded-tl-sm' }}">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $history->status_badge_class }}">
                {{ $history->status_label }}
            </span>
            <span class="text-[11px] text-gray-500">{{ $history->creator?->name ?? 'System' }}</span>
        </div>
        @if($bubbleText)
        <p class="mt-1.5 text-sm text-gray-700 leading-relaxed">{{ $bubbleText }}</p>
        @endif
        @if($lampirans->isNotEmpty() || $lampiran)
        <div class="mt-2 flex flex-col gap-1.5">
            @foreach($lampirans as $lamp)
                @include('components.lampiran-item', ['lampiran' => $lamp])
            @endforeach
            @if($lampirans->isEmpty() && $lampiran)
                @include('components.lampiran-item', ['lampiran' => $lampiran])
            @endif
        </div>
        @endif
        <p class="mt-1.5 text-[11px] text-gray-400 text-right">{{ $history->created_at->format('d M Y H:i') }}</p>
    </div>
</div>