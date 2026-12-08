@extends('admin.layouts.app')

@section('title', 'Report SIRS')

@section('content')
<div class="w-full mx-auto">
    @include('reports._report', [
        'pengajuans' => $pengajuans,
        'summaryCards' => $summaryCards,
        'columns' => $columns,
        'labels' => [
            'created_at' => 'Tgl Dibuka',
            'started_at' => 'Tgl Dalam Proses',
            'response_time' => 'Waktu Respond',
            'closed_at' => 'Tgl Ditutup',
            'waktu_proses' => 'Waktu Selesai',
            'confirmed_at' => 'Tgl Dikonfirmasi',
        ],
        'route' => $route,
        'detailRoute' => $detailRoute,
        'exportRoute' => $exportRoute,
        'exportAction' => $exportAction,
        'kategoris' => $kategoris,
        'jenisList' => $jenisList,
        'departments' => $departments,
        'years' => $years,
        'showJenis' => $showJenis,
        'showDepartment' => $showDepartment,
        'showYear' => $showYear,
        'selectable' => $selectable,
        'defaultJenis' => $defaultJenis,
        'compactFilter' => true,
        'statusColumns' => true,
        'respondSla' => $respondSla,
        'showRespondSlaInput' => $showRespondSlaInput,
    ])
</div>
@endsection

@push('scripts')
    @include('reports._report-scripts', ['exportRoute' => $exportRoute])
@endpush
