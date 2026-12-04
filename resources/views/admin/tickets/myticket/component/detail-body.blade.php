{{-- Isi modal detail tiket milik sendiri (dimuat via AJAX ?modal=1). Mirip halaman detail user, ringkas untuk modal. --}}
<div class="flex flex-wrap items-center gap-2">
    <span class="px-3 py-1 text-xs leading-5 font-medium rounded-full
        {{ $ticket->status === 'open' ? 'bg-blue-100 text-blue-800' :
        ($ticket->status === 'in_progress' ? 'bg-purple-100 text-purple-800' :
        ($ticket->status === 'pending' ? 'bg-yellow-100 text-yellow-800' :
        ($ticket->status === 'ditutup' ? 'bg-gray-100 text-gray-800' : 'bg-green-100 text-green-800'))) }}">
        {{ $ticket->status === 'open' ? 'Dibuka' :
        ($ticket->status === 'in_progress' ? 'Dalam Proses' :
        ($ticket->status === 'pending' ? 'Menunggu' :
        ($ticket->status === 'ditutup' ? 'Ditutup' : 'Selesai'))) }}
    </span>
    <span class="px-3 py-1 text-xs leading-5 font-medium rounded-full
        {{ $ticket->priority === 'low' ? 'bg-gray-100 text-gray-800' :
        ($ticket->priority === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800') }}">
        Prioritas {{ $ticket->priority === 'low' ? 'Rendah' : ($ticket->priority === 'medium' ? 'Sedang' : 'Tinggi') }}
    </span>
    <span class="text-sm font-medium text-gray-700">Tiket #{{ $ticket->ticket_number }}</span>
    <span class="text-xs text-gray-500 ml-auto">Dibuat: {{ $ticket->created_at->format('d M Y H:i') }}</span>
</div>

<div class="grid grid-cols-2 gap-3 mt-4">
    <div class="bg-gray-50 p-3 rounded-lg border border-gray-100">
        <h3 class="text-xs font-medium text-gray-500 mb-1">Kategori</h3>
        <p class="text-sm text-gray-800">{{ ucfirst($ticket->category) }}</p>
    </div>
    <div class="bg-gray-50 p-3 rounded-lg border border-gray-100">
        <h3 class="text-xs font-medium text-gray-500 mb-1">Departemen</h3>
        <p class="text-sm text-gray-800">{{ $ticket->department?->name }}</p>
    </div>
    <div class="bg-gray-50 p-3 rounded-lg border border-gray-100">
        <h3 class="text-xs font-medium text-gray-500 mb-1">Gedung</h3>
        <p class="text-sm text-gray-800">
            {{ $ticket->building?->name ?? '-' }}
        </p>
    </div>
    <div class="bg-gray-50 p-3 rounded-lg border border-gray-100">
        <h3 class="text-xs font-medium text-gray-500 mb-1">Lokasi</h3>
        <p class="text-sm text-gray-800">{{ $ticket->lokasi?->name }}</p>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-3">
    <div>
        <h3 class="text-xs font-medium text-gray-500 mb-1">Foto Tiket</h3>
        <div class="bg-gray-50 p-2 rounded-lg border border-gray-100 h-40 flex items-center justify-center overflow-hidden">
            @php $initialLampiran = \App\Support\Conversation::initialLampirans($ticket)->first(); @endphp
            @if($initialLampiran && $initialLampiran->isPdf())
            <a href="{{ $initialLampiran->url }}" target="_blank" title="{{ $initialLampiran->display_name }}"
                class="inline-flex max-w-full items-center gap-2 rounded-lg border border-red-100 bg-red-50 px-3 py-2 text-red-700 hover:bg-red-100">
                <svg class="h-5 w-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-6 4h4" />
                </svg>
                <span class="min-w-0 truncate text-xs font-medium">{{ \Illuminate\Support\Str::limit($initialLampiran->display_name, 20) }}</span>
            </a>
            @elseif($initialLampiran)
            <img src="{{ asset('storage/' . $initialLampiran->path) }}" alt="Foto Tiket"
                class="max-w-full max-h-full object-contain rounded">
            @else
            <p class="text-xs text-gray-500">Tidak ada lampiran</p>
            @endif
        </div>
    </div>
    <div>
        <h3 class="text-xs font-medium text-gray-500 mb-1">Deskripsi Masalah</h3>
        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100 h-40 overflow-auto">
            <p class="text-sm text-gray-700 whitespace-pre-line">{{ $ticket->description }}</p>
        </div>
    </div>
</div>

@if($ticket->admin_notes)
<div class="mt-3">
    <h3 class="text-xs font-medium text-gray-500 mb-1">Catatan Admin</h3>
    <div class="bg-blue-50 p-3 rounded-lg border border-blue-100">
        <p class="text-sm whitespace-pre-line text-gray-800">{{ $ticket->admin_notes }}</p>
    </div>
</div>
@endif

<div class="mt-4">
    <h3 class="text-sm font-medium text-gray-800 mb-2">Riwayat Status</h3>
    <div class="bg-gray-50 rounded-lg border border-gray-100 p-3">
        <ul class="space-y-2 text-xs">
            <li class="flex justify-between"><span class="font-medium text-gray-700">Dibuat</span><span class="text-gray-500">{{ $ticket->created_at->format('d M Y H:i') }}</span></li>
            @if($ticket->in_progress_at)
            <li class="flex justify-between"><span class="font-medium text-gray-700">Dalam Proses</span><span class="text-gray-500">{{ $ticket->in_progress_at->format('d M Y H:i') }}</span></li>
            @endif
            @if($ticket->closed_at)
            <li class="flex justify-between"><span class="font-medium text-gray-700">Ditutup</span><span class="text-gray-500">{{ $ticket->closed_at->format('d M Y H:i') }}</span></li>
            @endif
            @if($ticket->user_confirmed_at)
            <li class="flex justify-between"><span class="font-medium text-gray-700">Dikonfirmasi</span><span class="text-gray-500">{{ $ticket->user_confirmed_at->format('d M Y H:i') }}</span></li>
            @endif
        </ul>
    </div>
</div>

@php
$allResponses = \App\Support\Conversation::responses($ticket);
@endphp
<div class="mt-4">
    <h3 class="text-sm font-medium text-gray-800 mb-2">Riwayat Percakapan</h3>
    <div class="bg-white rounded-lg border border-gray-100 overflow-hidden">
        @include('components.conversation-history', ['responses' => $allResponses, 'pengajuName' => 'Anda'])
    </div>
</div>
