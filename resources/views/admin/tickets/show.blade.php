@extends('admin.layouts.app')

@section('title', 'Proses Tiket')

@section('content')
<div class="w-full">
    <!-- Back Button -->
    {{-- <div class="mb-3">
        <a href="{{ route('admin.tickets.index') }}"
            class="inline-flex items-center text-white bg-blue-600 hover:bg-blue-700 px-3 py-2 rounded-lg transition-all duration-200 text-sm">
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18">
                </path>
            </svg>
            Kembali ke Daftar Tiket
        </a>
    </div> --}}

    <!-- Main Content Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
        <!-- Ticket Details Column -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden ticket-container">
                <!-- Status Bar -->
                <div class="bg-white px-4 py-3 border-b border-gray-100">
                    <div class="flex flex-col space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="text-sm font-medium text-gray-800">Tiket
                                    #{{ $ticket->ticket_number }}</span>
                                <span class="text-sm text-gray-600">Pengaju: <span class="font-semibold text-gray-900">{{ $ticket->pemohon?->name ?? '-' }}</span></span>
                                <span class="px-3 py-1 text-sm leading-5 font-medium rounded-full 
                                    {{ $ticket->status === 'open' ? 'bg-blue-100 text-blue-800' : 
                                   ($ticket->status === 'in_progress' ? 'bg-purple-100 text-purple-800' : 
                                       ($ticket->status === 'pending' ? 'bg-yellow-100 text-yellow-800' : 
                                   ($ticket->status === 'ditutup' ? 'bg-gray-100 text-gray-800' :
                                   'bg-green-100 text-green-800'))) }}">
                                    {{ $ticket->status === 'open' ? 'Dibuka' : 
                                       ($ticket->status === 'in_progress' ? 'Dalam Proses' : 
                                       ($ticket->status === 'pending' ? 'Menunggu' : 
                                       ($ticket->status === 'ditutup' ? 'Ditutup' : 
                                       'Selesai'))) }}
                                </span>
                                <form action="{{ route('admin.tickets.priority', $ticket) }}" method="POST" class="inline-block">
                                    @csrf
                                    @method('PUT')
                                    <select name="prioritas" required onchange="this.form.submit()"
                                        class="px-2 py-0.5 text-xs leading-5 font-medium rounded-full text-white border-0 cursor-pointer {{ $ticket->prioritas === 'low' ? 'bg-gray-600' : ($ticket->prioritas === 'medium' ? 'bg-yellow-600' : 'bg-red-600') }}">
                                        <option value="low" @selected($ticket->prioritas === 'low') class="bg-gray-600 text-white">Rendah</option>
                                        <option value="medium" @selected($ticket->prioritas === 'medium') class="bg-yellow-600 text-white">Sedang</option>
                                        <option value="high" @selected($ticket->prioritas === 'high') class="bg-red-600 text-white">Tinggi</option>
                                    </select>
                                </form>
                            </div>
                            <div class="text-sm text-gray-600">
                                {{ $ticket->created_at->format('d M Y H:i') }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Ticket Content -->
                <div class="p-3">
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <div>
                            <h3 class="text-sm font-medium text-gray-500 mb-1">Kategori</h3>
                            <p class="text-sm text-gray-800">{{ ucfirst($ticket->category) }}</p>
                        </div>
                        <div>
                            <h3 class="text-sm font-medium text-gray-500 mb-1">Departemen</h3>
                            <p class="text-sm text-gray-800">{{ $ticket->department?->name }}</p>
                        </div>
                        <div>
                            <h3 class="text-sm font-medium text-gray-500 mb-1">Gedung</h3>
                            <p class="text-sm text-gray-800">{{ $ticket->building?->name }}</p>
                        </div>
                        <div>
                            <h3 class="text-sm font-medium text-gray-500 mb-1">Lokasi</h3>
                            <p class="text-sm text-gray-800">{{ $ticket->lokasi?->name }}</p>
                        </div>
                    </div>

                    <!-- Tiket Information and Photo -->
                    <div class="grid grid-cols-2 gap-3">
                        <!-- Foto Tiket -->
                        <div>
                            <h3 class="text-sm font-medium text-gray-500 mb-2">Foto Tiket</h3>
                            <div
                                class="bg-gray-50 p-2 rounded-lg border border-gray-100 h-32 flex items-center justify-center">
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
                                <a href="{{ asset('storage/' . $initialLampiran->path) }}" target="_blank" title="Klik untuk perbesar"
                                    onclick="openTicketPhoto(event, '{{ asset('storage/' . $initialLampiran->path) }}')"
                                    class="flex items-center justify-center h-full max-h-full max-w-full overflow-hidden cursor-zoom-in group relative">
                                    <img src="{{ asset('storage/' . $initialLampiran->path) }}" alt="Foto Tiket - klik untuk perbesar"
                                        class="max-w-full max-h-28 object-contain rounded-lg shadow-sm group-hover:opacity-90 transition"
                                        onerror="this.onerror=null; this.closest('a').outerHTML = '<div class=\'text-center p-4\'><svg class=\'mx-auto h-12 w-12 text-gray-400\' fill=\'none\' viewBox=\'0 0 24 24\' stroke=\'currentColor\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'1\' d=\'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z\'></path></svg><p class=\'mt-2 text-sm text-gray-500\'>Gagal memuat gambar</p></div>';">
                                    <span
                                        class="absolute bottom-1 right-1 bg-black bg-opacity-50 text-white text-[10px] px-2 py-0.5 rounded opacity-0 group-hover:opacity-100 transition">Perbesar</span>
                                </a>
                                @else
                                <div class="text-center">
                                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1"
                                            d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z">
                                        </path>
                                    </svg>
                                    <p class="mt-2 text-gray-500">Tidak ada lampiran</p>
                                </div>
                                @endif
                            </div>
                        </div>

                        
                        <!-- Deskripsi Tiket -->
                        <div>
                            <h3 class="text-sm font-medium text-gray-500 mb-2">Deskripsi</h3>
                            <div class="bg-gray-50 p-2 rounded-lg border border-gray-100 h-32 overflow-auto">
                                <p class="text-sm whitespace-pre-line text-gray-800">{{ $ticket->description }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Penanggung Jawab -->
                    @if(($ticket->penugasan && $ticket->penugasan->isNotEmpty()) || (!empty($canAssign) && !empty($candidates) && $candidates->isNotEmpty()))
                    @php $pjNames = ($activePj ?? collect())->pluck('user.name')->filter()->join(', '); @endphp
                    <div class="mt-3 pt-3 border-t border-gray-100">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                                <span class="text-xs font-medium text-gray-500 flex-shrink-0">Penanggung Jawab:</span>
                                <span class="text-xs text-gray-800 truncate" title="{{ $pjNames }}">{{ $pjNames ?: 'Belum ada PJ' }}</span>
                            </div>
                            @if(!empty($canAssign) && !empty($candidates) && $candidates->isNotEmpty())
                            <details class="group flex-shrink-0">
                                <summary class="list-none cursor-pointer inline-flex items-center gap-1 px-2 py-1 rounded-md text-[11px] font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 whitespace-nowrap">
                                    Ubah PJ
                                    <svg class="w-3 h-3 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </summary>
                                <form method="POST" action="{{ route('user.pengajuan.assign', $ticket) }}" class="mt-1.5 flex gap-1.5 items-start">
                                    @csrf
                                    @include('components.searchable-multiselect', [
                                        'name' => 'user_ids[]',
                                        'options' => $candidates,
                                        'selected' => ($activePj ?? collect())->pluck('user_id')->all(),
                                        'placeholder' => 'Pilih penanggung jawab…',
                                        'searchPlaceholder' => 'Cari nama…',
                                        'compact' => true,
                                    ])
                                    <button type="submit" class="px-2.5 py-1.5 bg-blue-600 text-white rounded-md text-[11px] font-semibold whitespace-nowrap hover:bg-blue-700">Simpan</button>
                                </form>
                            </details>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Ticket Timeline -->
                    <div class="mt-2">
                        <h3 class="text-sm font-medium text-gray-800 mb-1">Riwayat Status Tiket</h3>
                        <div class="bg-gray-50 rounded-lg border border-gray-100 p-2">
                            <div class="flex items-center">
                                <!-- Timeline Line -->
                                <div class="relative flex items-center justify-between w-full">
                                    <!-- Created -->
                                    <div class="relative flex flex-col items-center">
                                        <div
                                            class="w-6 h-6 flex items-center justify-center rounded-full bg-green-500 text-white">
                                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd"
                                                    d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                    clip-rule="evenodd"></path>
                                            </svg>
                                        </div>
                                        <div class="mt-1 text-center">
                                            <h4 class="text-xs font-medium text-gray-800">Dibuat</h4>
                                            <p class="text-xs text-gray-500">
                                                {{ $ticket->created_at->format('d M Y H:i') }}</p>
                                        </div>
                                        <!-- Line to next status -->
                                        @if($ticket->in_progress_at || $ticket->closed_at || $ticket->user_confirmed_at)
                                        <div class="absolute top-3 left-full w-full h-0.5 bg-gray-200"></div>
                                        @endif
                                    </div>

                                    <!-- In Progress -->
                                    @if($ticket->in_progress_at)
                                    <div class="relative flex flex-col items-center">
                                        <div
                                            class="w-6 h-6 flex items-center justify-center rounded-full bg-purple-500 text-white">
                                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z"
                                                    clip-rule="evenodd"></path>
                                            </svg>
                                        </div>
                                        <div class="mt-1 text-center">
                                            <h4 class="text-xs font-medium text-gray-800">Dalam Proses</h4>
                                            <p class="text-xs text-gray-500">
                                                {{ $ticket->in_progress_at->format('d M Y H:i') }}</p>
                                        </div>
                                        <!-- Line to next status -->
                                        @if($ticket->closed_at || $ticket->user_confirmed_at)
                                        <div class="absolute top-3 left-full w-full h-0.5 bg-gray-200"></div>
                                        @endif
                                    </div>
                                    @endif

                                    <!-- Closed -->
                                    @if($ticket->closed_at)
                                    <div class="relative flex flex-col items-center">
                                        <div
                                            class="w-6 h-6 flex items-center justify-center rounded-full bg-yellow-500 text-white">
                                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                                                    clip-rule="evenodd"></path>
                                            </svg>
                                        </div>
                                        <div class="mt-1 text-center">
                                            <h4 class="text-xs font-medium text-gray-800">Ditutup</h4>
                                            <p class="text-xs text-gray-500">
                                                {{ $ticket->closed_at->format('d M Y H:i') }}</p>
                                        </div>
                                        <!-- Line to next status -->
                                        @if($ticket->user_confirmed_at)
                                        <div class="absolute top-3 left-full w-full h-0.5 bg-gray-200"></div>
                                        @endif
                                    </div>
                                    @endif

                                    <!-- Confirmed -->
                                    @if($ticket->user_confirmed_at)
                                    <div class="relative flex flex-col items-center">
                                        <div
                                            class="w-6 h-6 flex items-center justify-center rounded-full bg-green-600 text-white">
                                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd"
                                                    d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                    clip-rule="evenodd"></path>
                                            </svg>
                                        </div>
                                        <div class="mt-1 text-center">
                                            <h4 class="text-xs font-medium text-gray-800">Dikonfirmasi</h4>
                                            <p class="text-xs text-gray-500">
                                                {{ $ticket->user_confirmed_at->format('d M Y H:i') }}</p>
                                        </div>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Conversation History Column -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-lg shadow-sm border border-gray-100 h-full conversation-container">
                <!-- Conversation Header -->
                <div class="bg-white px-4 py-3 border-b border-gray-100">
                    <h3 class="text-base font-medium text-gray-800">Riwayat Percakapan</h3>
                </div>

                <!-- Conversation Content -->
                @php
                $allResponses = \App\Support\Conversation::responses($ticket);
                $pengajuName = $ticket->pemohon?->name ?? 'Pengaju';
                @endphp

                @php
                    $debugPercakapan = ($ticket->id === 15 || request()->boolean('debug_percakapan')) ? [
                        'pesans' => $ticket->pesans->map(fn ($p) => [
                            'id' => $p->id,
                            'sender_id' => $p->sender_id,
                            'sender_type' => $p->sender_type,
                            'sender_name' => $p->sender?->name,
                            'body' => $p->body,
                            'created_at' => $p->created_at?->toDateTimeString(),
                        ])->values()->all(),
                        'historis' => $ticket->historis->map(fn ($h) => [
                            'id' => $h->id,
                            'action' => $h->action,
                            'status' => $h->status,
                            'actor_id' => $h->actor_id,
                            'actor_type' => $h->actor_type,
                            'actor_name' => $h->actor?->name,
                            'notes' => $h->notes,
                            'created_at' => $h->created_at?->toDateTimeString(),
                        ])->values()->all(),
                        'lampirans' => $ticket->lampirans->map(fn ($l) => [
                            'id' => $l->id,
                            'pesan_id' => $l->pesan_id,
                            'histori_id' => $l->histori_id,
                            'kind' => $l->kind,
                            'path' => $l->path,
                        ])->values()->all(),
                        'allResponses' => $allResponses,
                        'pengajuName' => $pengajuName,
                    ] : null;
                @endphp
                @if($debugPercakapan)
                <script>
                    (function () {
                        const debug = @json($debugPercakapan);
                        console.group('[Debug Riwayat Percakapan] /tickets/{{ $ticket->id }} ({{ $ticket->nomor }})');
                        console.log('pesans (raw)', debug.pesans);
                        console.log('historis (raw)', debug.historis);
                        console.log('lampirans', debug.lampirans);
                        console.log('allResponses (final render)', debug.allResponses);
                        console.log('pengajuName', debug.pengajuName);
                        console.groupEnd();
                    })();
                </script>
                @endif

                @include('components.conversation-history', ['responses' => $allResponses, 'pengajuName' => $pengajuName])
            </div>
        </div>
    </div>

    <!-- Admin Response Form -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
            <h3 class="text-base font-semibold text-gray-800">
                @if($ticket->status === 'in_progress')
                Balasan Admin
                @else
                Tanggapan Admin
                @endif
            </h3>
            <span class="text-xs text-gray-500">Aksi wajib: isi catatan, lalu pilih aksi di kanan bawah</span>
        </div>
        <div class="p-4">
            <form action="{{ route('admin.tickets.update', $ticket) }}" method="POST" enctype="multipart/form-data"
                class="space-y-3" data-ticket-update>
                @csrf
                @method('PUT')
                {{-- Diisi otomatis oleh JS saat submit; fallback-nya `action` tombol. --}}
                <input type="hidden" name="status" id="ticket-target-status" value="">

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <!-- Message Input (2/3) -->
                    <div class="lg:col-span-2">
                        <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">
                            @if($ticket->status === 'in_progress')
                            Pesan Balasan
                            @else
                            Catatan Tanggapan
                            @endif
                        </label>
                        <textarea id="notes" name="notes" rows="4" required
                            class="w-full h-full min-h-[7rem] px-3 py-2 text-sm rounded-lg border border-gray-200 focus:ring-2 focus:ring-blue-100 focus:border-blue-400 transition-colors resize-y"
                            placeholder="Ketik pesan Anda di sini...">{{ old('notes', $ticket->admin_notes) }}</textarea>
                    </div>

                    <!-- Image Upload (1/3) -->
                    <div class="lg:col-span-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Lampirkan Foto / PDF <span class="text-gray-400 font-normal">(opsional)</span>
                        </label>
                        <label for="photo-upload" class="block border border-dashed border-gray-300 rounded-lg p-3 text-center cursor-pointer hover:border-blue-400 hover:bg-blue-50/50 transition-colors min-h-[7rem] flex flex-col items-center justify-center">
                            <input type="file" name="photo" accept="image/*,.pdf,application/pdf" class="sr-only" id="photo-upload"
                                onchange="handleImagePreview(this)">
                            <div id="upload-placeholder" class="flex flex-col items-center justify-center">
                                <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z">
                                    </path>
                                </svg>
                                <span class="mt-1 text-sm font-medium text-blue-600 hover:text-blue-700">Unggah Foto / PDF</span>
                                <span class="mt-0.5 text-[11px] text-gray-500">Maks 5MB · JPG/PNG/GIF/PDF · <span id="photo-name">Belum ada file</span></span>
                            </div>
                            <div id="image-preview" class="hidden">
                                <img src="" alt="Preview" class="max-h-28 mx-auto rounded" id="preview-image">
                                <span id="photo-name-preview" class="mt-1 block text-xs text-gray-500"></span>
                                <button type="button" onclick="event.preventDefault();removeImage()"
                                    class="mt-1 inline-flex text-xs font-medium text-red-600 hover:text-red-700">
                                    Hapus Foto
                                </button>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap justify-end items-center gap-2 pt-1">
                    @if($ticket->status === 'in_progress')
                    <button type="submit" name="action" value="reply"
                        class="inline-flex items-center gap-2 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-all shadow-sm text-sm font-medium">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                        Kirim Balasan
                    </button>
                    <button type="submit" name="action" value="close" data-ticket-status="pending_confirmation"
                        class="inline-flex items-center gap-2 bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 transition-all shadow-sm text-sm font-medium">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Tutup Tiket
                    </button>
                    @else
                    <button type="submit" name="action" value="start" data-ticket-status="in_progress"
                        class="inline-flex items-center gap-2 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-all shadow-sm text-sm font-medium">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        Tandai sebagai Dalam Proses
                    </button>
                    <button type="submit" name="action" value="close" data-ticket-status="pending_confirmation"
                        class="inline-flex items-center gap-2 bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 transition-all shadow-sm text-sm font-medium">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Tutup Tiket
                    </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.ticket-container {
    min-height: 350px;
    max-height: fit-content;
    height: auto;
    overflow: visible;
}

.conversation-container {
    min-height: 350px;
    /* Jangan pakai height:100% + JS yang menyamakan tinggi dengan kolom kiri:
       itu membuat kolom kanan ikut memanjang tanpa batas sehingga area pesan
       tidak pernah overflow. Cukup batasi tinggi maksimum. */
    max-height: calc(100vh - 6rem);
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

@media (min-width: 1024px) {

    .ticket-container,
    .conversation-container {
        position: sticky;
        top: 1rem;
    }
}
</style>

<script>
function handleImagePreview(input) {
    const preview = document.getElementById('image-preview');
    const placeholder = document.getElementById('upload-placeholder');
    const previewImg = document.getElementById('preview-image');
    const photoNamePreview = document.getElementById('photo-name-preview');
    const photoName = document.getElementById('photo-name');

    if (input.files && input.files[0]) {
        const file = input.files[0];

        photoNamePreview.textContent = file.name;
        photoName.textContent = file.name;
        preview.classList.remove('hidden');
        placeholder.classList.add('hidden');

        // PDF tidak bisa dipreview sebagai <img>: cukup tampilkan nama filenya.
        if (file.type === 'application/pdf') {
            previewImg.removeAttribute('src');
            previewImg.classList.add('hidden');
            return;
        }

        const reader = new FileReader();

        reader.onload = function(e) {
            previewImg.src = e.target.result;
            previewImg.classList.remove('hidden');
        }

        reader.readAsDataURL(file);
    }
}

function removeImage() {
    const input = document.getElementById('photo-upload');
    const preview = document.getElementById('image-preview');
    const placeholder = document.getElementById('upload-placeholder');
    const photoName = document.getElementById('photo-name');
    const previewImg = document.getElementById('preview-image');

    input.value = '';
    preview.classList.add('hidden');
    placeholder.classList.remove('hidden');
    photoName.textContent = 'Belum ada file';
    if (previewImg) {
        previewImg.removeAttribute('src');
        previewImg.classList.remove('hidden');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // JANGAN menyamakan tinggi kolom percakapan dengan kolom kiri: itu memaksa
    // container tumbuh mengikuti isi sehingga overflow-y tidak pernah aktif.
    // Tinggi kini dibatasi lewat CSS (.conversation-messages max-height).
    // Yang dibutuhkan hanya: mulai dari pesan terbaru (paling bawah).
    const messages = document.querySelector('.conversation-messages');
    if (messages) {
        messages.scrollTop = messages.scrollHeight;
    }

    // Pastikan `status` selalu ikut terkirim. Tombol hanya membawa `action`;
    // `data-ticket-status` dipindahkan ke hidden input saat submit supaya
    // controller tidak pernah menerima request tanpa status (dulu jadi
    // "sukses" padahal status tiket tidak berubah).
    const ticketForm = document.querySelector('form[data-ticket-update]');
    if (ticketForm) {
        ticketForm.addEventListener('submit', function(event) {
            const target = ticketForm.querySelector('#ticket-target-status');
            if (!target) return;
            target.value = (event.submitter && event.submitter.dataset.ticketStatus) || '';
        });
    }
});

function openTicketPhoto(e, src) {
    e.preventDefault();
    const modal = document.getElementById('ticketPhotoModal');
    const img = document.getElementById('ticketPhotoModalImg');
    const link = document.getElementById('ticketPhotoModalLink');
    if (!modal || !img) {
        window.open(src, '_blank');
        return;
    }
    img.src = src;
    if (link) link.href = src;
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeTicketPhoto() {
    const modal = document.getElementById('ticketPhotoModal');
    if (!modal) return;
    modal.classList.add('hidden');
    document.body.style.overflow = 'auto';
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeTicketPhoto();
});
</script>

<!-- Lightbox Foto Tiket -->
<div id="ticketPhotoModal" class="fixed inset-0 bg-black bg-opacity-75 hidden z-50" onclick="if(event.target===this)closeTicketPhoto()">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="relative max-w-4xl w-full">
            <button type="button" onclick="closeTicketPhoto()"
                class="absolute -top-10 right-0 text-white hover:text-gray-300 text-sm flex items-center gap-1">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
                Tutup
            </button>
            <img id="ticketPhotoModalImg" src="" alt="Foto Tiket"
                class="max-h-[85vh] w-auto mx-auto rounded-lg shadow-2xl">
            <div class="text-center mt-3">
                <a id="ticketPhotoModalLink" href="#" target="_blank" class="text-sm text-blue-300 hover:text-blue-100 underline">
                    Buka ukuran penuh di tab baru
                </a>
            </div>
        </div>
    </div>
</div>


@endsection