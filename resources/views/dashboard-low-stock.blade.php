@extends('layouts/default')

@section('title')
    {{ trans('presentation.attention_low_stock_title') }}
    @parent
@stop

@section('content')
    <x-container>
        <section class="box box-default" aria-label="{{ trans('presentation.attention_low_stock_title') }}">
            <div class="box-body">
                <x-dashboard.low-stock />
            </div>
            <div class="box-footer">
                <a href="{{ route('home') }}#dashboard-overview">{{ trans('general.dashboard') }}</a>
            </div>
        </section>
    </x-container>
@stop

@include('partials.bootstrap-table')
