{{--
    Partial tabel + pagination report pengajuan.
    Memakai variabel yang disiapkan oleh reports._report (visibleColumns, pengajuans, dll).
--}}
@php
    $tableFixed = $tableFixed ?? false;
@endphp
<style>
.report-table.table-fixed th,
.report-table.table-fixed td {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
<div class="overflow-x-auto">
    <table class="report-table w-full divide-y divide-gray-200 {{ $tableFixed ? 'table-fixed' : '' }}">
        <thead class="bg-gray-50">
            <tr>
                @if($selectable)
                    <th scope="col" class="px-4 py-3 text-left">
                        <input type="checkbox" id="selectAll"
                            class="rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                    </th>
                @endif
                @foreach($visibleColumns as $column)
                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                        @if(in_array($column, $sortable, true))
                            <a href="{{ $sortUrl($column) }}" class="inline-flex items-center hover:text-blue-600">
                                {{ $labels[$column] ?? $column }}
                                <span class="ml-1 text-gray-400">
                                    {{ $sort === $column ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                </span>
                            </a>
                        @else
                            {{ $labels[$column] ?? $column }}
                        @endif
                        @if($column === 'response_time')
                            <div class="text-[10px] font-normal text-gray-400 normal-case tracking-normal">
                                {{ $statusColumns ? 'Dalam Proses − Dibuka' : 'started_at − created_at' }}
                            </div>
                        @elseif($column === 'waktu_proses')
                            <div class="text-[10px] font-normal text-gray-400 normal-case tracking-normal">
                                {{ $statusColumns ? 'Ditutup − Dalam Proses' : 'closed_at − started_at' }}
                            </div>
                        @elseif($column === 'kinerja')
                            <div class="text-[10px] font-normal text-gray-400 normal-case tracking-normal">
                                {{ $statusColumns ? 'respond ≤ '.$respondSla.' menit sejak Dibuka' : 'response ≤ '.$respondSla.' menit sejak created_at' }}
                            </div>
                        @elseif($statusColumns && $column === 'created_at')
                            <div class="text-[10px] font-normal text-gray-400 normal-case tracking-normal">status Dibuka</div>
                        @elseif($statusColumns && $column === 'started_at')
                            <div class="text-[10px] font-normal text-gray-400 normal-case tracking-normal">status Dalam Proses</div>
                        @elseif($statusColumns && $column === 'closed_at')
                            <div class="text-[10px] font-normal text-gray-400 normal-case tracking-normal">status Ditutup</div>
                        @elseif($statusColumns && $column === 'confirmed_at')
                            <div class="text-[10px] font-normal text-gray-400 normal-case tracking-normal">status Dikonfirmasi</div>
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200">
            @forelse($pengajuans as $pengajuan)
                <tr class="{{ $detailRoute ? 'cursor-pointer hover:bg-gray-100' : 'hover:bg-gray-50' }} transition-colors"
                    @if($detailRoute) onclick="window.location='{{ route($detailRoute, $pengajuan) }}'" @endif>
                    @if($selectable)
                        <td class="px-4 py-3 whitespace-nowrap" onclick="event.stopPropagation();">
                            <input type="checkbox" name="selected_ids[]" value="{{ $pengajuan->id }}"
                                class="report-checkbox rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50"
                                onclick="event.stopPropagation();">
                        </td>
                    @endif
                    @foreach($visibleColumns as $column)
                        @switch($column)
                            @case('nomor')
                                <td class="px-4 py-3 whitespace-nowrap text-sm">
                                    @if($detailRoute)
                                        <a href="{{ route($detailRoute, $pengajuan) }}"
                                            class="font-medium text-blue-600 hover:text-blue-800">
                                            {{ $pengajuan->nomor }}
                                        </a>
                                    @else
                                        <span class="font-medium text-gray-900">{{ $pengajuan->nomor }}</span>
                                    @endif
                                </td>
                                @break

                            @case('tanggal')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600"
                                    @if(($d = $pengajuan->tanggal ?? $pengajuan->created_at))
                                        title="{{ $d->format('l, d F Y H:i:s') }} · {{ $d->diffForHumans() }}"
                                    @endif>
                                    {{ ($pengajuan->tanggal ?? $pengajuan->created_at)?->format('d/m/Y H:i') ?? '-' }}
                                </td>
                                @break

                            @case('created_at')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600"
                                    @if($pengajuan->created_at)
                                        title="{{ $pengajuan->created_at->format('l, d F Y H:i:s') }} · {{ $pengajuan->created_at->diffForHumans() }}"
                                    @endif>
                                    {{ $pengajuan->created_at?->format('d/m/Y H:i') ?? '-' }}
                                </td>
                                @break

                            @case('started_at')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600"
                                    @if($pengajuan->started_at)
                                        title="{{ $pengajuan->started_at->format('l, d F Y H:i:s') }} · {{ $pengajuan->started_at->diffForHumans() }}"
                                    @endif>
                                    {{ $pengajuan->started_at?->format('d/m/Y H:i') ?? '-' }}
                                </td>
                                @break

                            @case('pemohon')
                                <td class="px-4 py-3 text-sm text-gray-600 max-w-[14rem] truncate"
                                    title="{{ $pengajuan->pemohon_nama ?? $pengajuan->pemohon?->name ?? '-' }}">
                                    {{ $pengajuan->pemohon_nama ?? $pengajuan->pemohon?->name ?? '-' }}
                                </td>
                                @break

                            @case('jenis')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600 max-w-[16rem] truncate"
                                    title="{{ $pengajuan->kategori?->jenisNames ?? '-' }}">
                                    {{ $pengajuan->kategori?->jenisNames ?? '-' }}
                                </td>
                                @break

                            @case('kategori')
                                <td class="px-4 py-3 text-sm text-gray-600 max-w-[13rem] truncate"
                                    title="{{ $pengajuan->kategori?->name ?? '-' }}">
                                    {{ $pengajuan->kategori?->name ?? '-' }}
                                </td>
                                @break

                            @case('department')
                                <td class="px-4 py-3 text-sm text-gray-600 max-w-[12rem] truncate"
                                    title="{{ $pengajuan->department?->name ?? '-' }}">
                                    {{ $pengajuan->department?->name ?? '-' }}
                                </td>
                                @break

                            @case('lokasi')
                                <td class="px-4 py-3 text-sm text-gray-600 max-w-[12rem] truncate"
                                    title="{{ $pengajuan->lokasi?->name ?? $pengajuan->building?->name ?? '-' }}">
                                    {{ $pengajuan->lokasi?->name ?? $pengajuan->building?->name ?? '-' }}
                                </td>
                                @break

                            @case('prioritas')
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full {{ $prioritasBadge($pengajuan->prioritas) }}">
                                        {{ $prioritasList[$pengajuan->prioritas] ?? ($pengajuan->prioritas ?: '-') }}
                                    </span>
                                </td>
                                @break

                            @case('status')
                                <td class="px-4 py-3 whitespace-nowrap"
                                    @if($pengajuan->status || $pengajuan->closed_at || $pengajuan->started_at || $pengajuan->user_confirmed_at)
                                        title="{{ implode(' · ', array_filter([
                                            'Status: '.($pengajuan->status ?? '-'),
                                            $pengajuan->started_at ? 'Diproses: '.$pengajuan->started_at->format('d/m/Y H:i') : null,
                                            $pengajuan->closed_at ? 'Selesai: '.$pengajuan->closed_at->format('d/m/Y H:i') : null,
                                            $pengajuan->user_confirmed_at ? 'Konfirmasi: '.$pengajuan->user_confirmed_at->format('d/m/Y H:i') : null,
                                        ])) }}"
                                    @endif>
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full {{ $statusBadge($pengajuan->status) }}">
                                        {{ $statuses[$pengajuan->status] ?? ($pengajuan->status ?: '-') }}
                                    </span>
                                </td>
                                @break

                            @case('pj')
                                <td class="px-4 py-3 text-sm text-gray-600 max-w-[14rem] truncate"
                                    title="{{ $pengajuan->nama_penanggung_jawab ?? '-' }}">
                                    {{ $pengajuan->nama_penanggung_jawab ?? '-' }}
                                </td>
                                @break

                            @case('response_time')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600"
                                    @if($pengajuan->created_at && $pengajuan->started_at)
                                        title="created_at {{ $pengajuan->created_at->format('d/m/Y H:i') }} → started_at {{ $pengajuan->started_at->format('d/m/Y H:i') }} · Δ {{ $formatDuration($pengajuan->created_at, $pengajuan->started_at) }}"
                                    @elseif($pengajuan->created_at)
                                        title="Belum ada respon sejak {{ $pengajuan->created_at->format('d/m/Y H:i') }}"
                                    @endif>
                                    @if($pengajuan->created_at && $pengajuan->started_at)
                                        {{ $formatDuration($pengajuan->created_at, $pengajuan->started_at) }}
                                    @elseif($pengajuan->created_at)
                                        <span class="text-gray-400">Belum direspon</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                @break

                            @case('waktu_proses')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600"
                                    @if($pengajuan->started_at && $pengajuan->closed_at)
                                        title="started_at {{ $pengajuan->started_at->format('d/m/Y H:i') }} → closed_at {{ $pengajuan->closed_at->format('d/m/Y H:i') }} · Δ {{ $formatDuration($pengajuan->started_at, $pengajuan->closed_at) }}"
                                    @elseif($pengajuan->started_at)
                                        title="Sedang diproses sejak {{ $pengajuan->started_at->format('d/m/Y H:i') }}"
                                    @endif>
                                    @if($pengajuan->started_at && $pengajuan->closed_at)
                                        {{ $formatDuration($pengajuan->started_at, $pengajuan->closed_at) }}
                                    @elseif($pengajuan->started_at)
                                        <span class="text-gray-400">Belum selesai</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                @break

                            @case('closed_at')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600"
                                    @if($pengajuan->closed_at)
                                        title="{{ $pengajuan->closed_at->format('l, d F Y H:i:s') }} · {{ $pengajuan->closed_at->diffForHumans() }}"
                                    @endif>
                                    {{ $pengajuan->closed_at?->format('d/m/Y H:i') ?? '-' }}
                                </td>
                                @break

                            @case('confirmed_at')
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600"
                                    @if($pengajuan->confirmed_at)
                                        title="{{ $pengajuan->confirmed_at->format('l, d F Y H:i:s') }} · {{ $pengajuan->confirmed_at->diffForHumans() }}"
                                    @endif>
                                    {{ $pengajuan->confirmed_at?->format('d/m/Y H:i') ?? '-' }}
                                </td>
                                @break

                            @case('kinerja')
                                <td class="px-4 py-3 whitespace-nowrap text-sm"
                                    @if($pengajuan->created_at && $pengajuan->started_at)
                                        title="created_at {{ $pengajuan->created_at->format('d/m/Y H:i') }} → started_at {{ $pengajuan->started_at->format('d/m/Y H:i') }} · Δ {{ $formatDuration($pengajuan->created_at, $pengajuan->started_at) }} (batas {{ $respondSla }} menit)"
                                    @elseif($pengajuan->created_at)
                                        title="created_at {{ $pengajuan->created_at->format('d/m/Y H:i') }} · belum direspon"
                                    @endif>
                                    @if($pengajuan->created_at && $pengajuan->started_at)
                                        @if($pengajuan->created_at->diffInMinutes($pengajuan->started_at) <= $respondSla)
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">Response ≤ {{ $respondSla }} Menit</span>
                                        @else
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">Response &gt; {{ $respondSla }} Menit</span>
                                        @endif
                                    @elseif($pengajuan->created_at)
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">Belum Direspon</span>
                                    @else
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">-</span>
                                    @endif
                                </td>
                                @break

                            @case('aksi')
                                <td class="px-4 py-3 whitespace-nowrap text-sm">
                                    <a href="{{ route($detailRoute, $pengajuan) }}"
                                        class="inline-flex items-center px-2.5 py-1.5 text-xs font-medium rounded-md bg-blue-50 text-blue-700 hover:bg-blue-100">
                                        Detail
                                    </a>
                                </td>
                                @break
                        @endswitch
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max($columnCount, 1) }}" class="px-6 py-10 text-center text-sm text-gray-500">
                        <p class="font-medium text-gray-700">Tidak ada data ditemukan</p>
                        <p class="mt-1">Coba ubah kata kunci atau reset filter.</p>
                        @if($activeFilters > 0)
                            <a href="{{ $route }}" class="inline-block mt-3 text-blue-600 hover:text-blue-800 underline text-sm">
                                Reset filter
                            </a>
                        @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="px-6 py-4 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <p class="text-sm text-gray-600">
        Menampilkan
        <span class="font-medium">{{ $pengajuans->firstItem() ?? 0 }}</span>–<span class="font-medium">{{ $pengajuans->lastItem() ?? 0 }}</span>
        dari <span class="font-medium">{{ $pengajuans->total() }}</span> data
    </p>
    <div>
        {{ $pengajuans->onEachSide(1)->appends(request()->query())->links() }}
    </div>
</div>
