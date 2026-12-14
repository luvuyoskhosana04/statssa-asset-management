@extends('projects.layout')
@section('title'){{ trans('projects.title') }} @parent @stop
@section('content')
@php
    $sampleUrl = route('projects.index', ['sample' => 1]);
    $portfolioUrl = route('projects.index', ['sample' => 1, 'tab' => 'analytics']);
    $detailUrl = route('projects.index', ['sample' => 1, 'screen' => 'project']);
    $officeUrl = route('projects.index', ['sample' => 1, 'screen' => 'office']);
    $projectName = 'Consumer Price Collection 2026';
    $projectCode = 'DEMO-CPI-2026';
    $headOffice = 'Head Office';
    $isDetail = in_array($screen, ['project', 'office'], true);
    $isOffice = $screen === 'office';
    $stages = ['issued' => 6, 'stock' => 2, 'receipt' => $isDetail ? 1 : 2];
    $stageLabels = ['issued' => trans('projects.assigned_rate'), 'stock' => trans('projects.reserved_stock')];
    $rows = [
        ['name' => $projectName, 'value' => 4500000, 'url' => $detailUrl],
        ['name' => 'Quarterly Labour Force Survey 2026', 'value' => 500000],
        ['name' => 'Other 7 projects', 'value' => 0],
    ];
@endphp
<div class="project-sample-nav">
    <nav class="project-tabs project-index-tabs" aria-label="{{ trans('projects.title') }}">
        <a href="{{ $sampleUrl }}" @if(!$isDetail && $tab !== 'analytics') aria-current="page" @endif>{{ trans('projects.all') }}</a>
        <a href="{{ $portfolioUrl }}" @if(!$isDetail && $tab === 'analytics') aria-current="page" @endif>{{ trans('projects.analytics_tab') }}</a>
        @if($isDetail)<a href="{{ $detailUrl }}" @if(!$isOffice) aria-current="page" @endif>{{ $projectName }}</a>@endif
        @if($isOffice)<a href="{{ $officeUrl }}" aria-current="page">{{ $headOffice }}</a>@endif
    </nav>
    <span class="project-status project-status-suspended">{{ trans('dashboard_reference.sample') }}</span>
    <a href="{{ route('projects.index', $tab === 'analytics' ? ['tab' => $tab] : []) }}">{{ trans('dashboard_reference.attention_show_current') }}</a>
</div>
<p class="help-block">{{ trans('projects.sample_coverage') }}</p>
@if($isDetail)
    <section class="project-portfolio-card project-sample-summary">
        <h2>{{ $isOffice ? $headOffice : $projectName }}</h2>
        <p>{{ $projectCode }} · {{ trans('projects.active') }}</p>
        <dl class="project-overview">
            <div><dt>{{ trans('projects.start_date') }}</dt><dd>01 Nov 2026</dd></div>
            <div><dt>{{ trans('projects.end_date') }}</dt><dd>31 Dec 2026</dd></div>
            <div><dt>{{ trans('general.data_source') }}</dt><dd>Project Source 1</dd></div>
            <div><dt>{{ trans('projects.code') }}</dt><dd>{{ $projectCode }}</dd></div>
        </dl>
    </section>
@endif
@if($isOffice)
    <dl class="project-overview project-office-totals project-portfolio-card">
        @foreach (['assets' => 9, 'assigned_rate' => 6, 'reserved_stock' => 2, 'analytics_stage_receipt' => 1, 'analytics_total_value' => 'R 45,000'] as $label => $value)
            <div><dt>{{ trans('projects.'.$label) }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
@endif
@if(!$isDetail && $tab === 'analytics')
    <div class="dashboard-reference project-stat-group">
        <div class="rf-attention-panel">
            <div class="rf-grid rf-attention">
                @foreach ([
                    ['title', 'fieldset', 9], ['assets', 'asset', 10], ['accessories', 'accessories', 9],
                    ['analytics_total_value', 'cost', 'R 50,000'], ['assigned_rate', 'checkedout', '6 / 10'], ['overdue', 'expiration', 0],
                ] as [$label, $icon, $value])
                    @include('projects.partials.portfolio-stat', ['stat' => ['label' => trans('projects.'.$label), 'icon' => $icon, 'value' => $value]])
                @endforeach
            </div>
        </div>
    </div>
@endif
<div class="project-portfolio-grid {{ $isOffice ? 'project-portfolio-pair' : '' }} project-directory-summary">
    @unless($isOffice)
        @unless(!$isDetail && $tab === 'analytics')
            <section class="project-portfolio-card">
                <h3>{{ trans('projects.portfolio_summary') }}</h3>
                <dl class="project-metric-list">
                    @foreach (($isDetail ? [trans('projects.analytics_total_value') => 'R 45,000', trans('projects.assets') => 9, trans('projects.accessories') => 4, trans('projects.people') => 5, trans('projects.current_asset_holders') => 1] : [trans('projects.title') => 9, trans('projects.assets') => 10, trans('projects.analytics_total_value') => 'R 50,000', trans('projects.accessories') => 9, trans('projects.allocation_cost') => 'R 0']) as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endunless
    @endunless
    <section class="project-portfolio-card">
        <h3>{{ trans('projects.assets_by_status') }}</h3>
        @include('projects.partials.status-breakdown')
    </section>
    <section class="project-portfolio-card">
        @if($isOffice)
            <h3>{{ trans('projects.current_asset_holders') }}</h3>
            <p><strong>Zanele Mthembu</strong></p>
            <p>6 {{ trans('projects.items_held') }} · R 30,000</p>
            <p>{{ trans('projects.analytics_total_value') }} <strong>R 45,000</strong></p>
        @elseif($isDetail)
            <h3>{{ trans('projects.returns_exceptions') }}</h3>
            <dl class="project-metric-list">
                @foreach (['overdue', 'analytics_lost', 'analytics_damaged'] as $label)<div><dt>{{ trans('projects.'.$label) }}</dt><dd>0</dd></div>@endforeach
            </dl>
        @else
            <h3>{{ trans('projects.purchase_by_project') }}</h3>
            @include('projects.partials.portfolio-bars', ['chartRows' => $rows, 'currency' => 'ZAR', 'metric' => 'value'])
        @endif
    </section>
    @if(!$isDetail && $tab === 'analytics')
        <section class="project-portfolio-card"><h3>{{ trans('projects.analytics_risk') }}</h3><p class="project-portfolio-total">R 0</p><p>{{ trans('projects.analytics_no_overdue') }}</p></section>
    @endif
</div>
@if($tab !== 'analytics' || $isDetail)
<section class="box box-default">
    <div class="box-header with-border"><h2 class="box-title">{{ trans($isOffice ? 'projects.assets' : ($isDetail ? 'projects.locations' : 'projects.all')) }}</h2></div>
    <div class="box-body">
        <div class="table-responsive" tabindex="0" role="region" aria-label="{{ trans($isOffice ? 'projects.assets' : ($isDetail ? 'projects.locations' : 'projects.all')) }}">
            <table class="table table-striped table-hover project-table">
                @if($isOffice)
                    <thead><tr>@foreach(['general.asset_tag', 'general.asset_model', 'general.status', 'general.assigned', 'projects.return_by'] as $label)<th scope="col">{{ trans($label) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach(['377100', '322315', 'REQ-P0004-8'] as $tag)
                            <tr><th scope="row">{{ $tag }}</th><td>Server HPE DL360</td><td>{{ trans($loop->last ? 'projects.analytics_stage_receipt' : 'projects.assigned_rate') }}</td><td>{{ $loop->last ? trans('general.unassigned') : 'Zanele Mthembu' }}</td><td>{{ $loop->last ? trans('projects.not_recorded') : '31 Dec 2026' }}</td></tr>
                        @endforeach
                    </tbody>
                @elseif($isDetail)
                    <thead><tr>@foreach(['general.location', 'projects.assets', 'projects.assigned_rate', 'projects.analytics_stage_stock', 'projects.analytics_stage_receipt', 'projects.purchase_value', 'general.action'] as $label)<th scope="col">{{ trans($label) }}</th>@endforeach</tr></thead>
                    <tbody><tr><th scope="row"><a href="{{ $officeUrl }}">{{ $headOffice }}</a></th><td>9</td><td>6</td><td>2</td><td>1</td><td>R 45,000</td><td><a href="{{ $officeUrl }}">{{ trans('projects.view_location') }}</a></td></tr></tbody>
                @else
                    <thead><tr>@foreach(['projects.result_project', 'projects.dates', 'general.status', 'projects.assets', 'projects.accessories', 'projects.purchase_value', 'projects.assets_by_status', 'projects.locations', 'general.action'] as $label)<th scope="col">{{ trans($label) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ([[$projectName, $projectCode, '01 Nov 2026 – 31 Dec 2026', 9, 4, '45,000', 1], ['Quarterly Labour Force Survey 2026', 'DEMO-QLFS-2026', '01 Nov 2026 – 31 Dec 2026', 1, 0, '5,000', 1], ['Community Infrastructure Survey', 'PROJECT-1001', '12 Nov 2026 – 31 Dec 2026', 0, 4, '0', 0], ['Stats SA Project 1', 'PROJECT-100', '12 Nov 2026 – 31 Dec 2026', 0, 1, '0', 0]] as [$name, $code, $dates, $assets, $accessories, $value, $locations])
                            <tr>
                                <th scope="row">{{ $name }}<small class="text-muted">{{ $code }}</small></th>
                                <td>{{ $dates }}</td><td><span class="project-status project-status-active">{{ trans('projects.active') }}</span></td>
                                <td>{{ $assets }}</td><td>{{ $accessories }}</td><td>R {{ $value }}</td>
                                <td>
                                    @if($assets)
                                        <div class="project-sample-strip" role="img" aria-label="{{ $loop->first ? $stageLabels['issued'].' 6, '.$stageLabels['stock'].' 2, ' : '' }}{{ trans('projects.analytics_stage_receipt') }} 1">
                                            @if($loop->first)<span class="analytics-stage-issued" style="flex:6">6</span><span class="analytics-stage-stock" style="flex:2">2</span>@endif
                                            <span class="analytics-stage-other" style="flex:1">1</span>
                                        </div>
                                    @else{{ trans('projects.directory_no_assets') }}@endif
                                </td>
                                <td>{{ $locations }}</td>
                                <td>@if($loop->first)<a href="{{ $detailUrl }}">{{ trans('projects.view') }}</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                @endif
            </table>
        </div>
    </div>
</section>
@endif
@stop
