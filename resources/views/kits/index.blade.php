@extends('layouts/default')

{{-- Web site Title --}}
@section('title')
  {{ trans('general.kits') }}
@parent
@stop

{{-- Content --}}
@section('content')
    <x-container>
        <x-box name="kits" class="record-list" sr_only_title>
            <x-slot:table_header>{{ trans('general.kits') }}</x-slot:table_header>

            <section class="kit-workspace-intro" aria-labelledby="kit-workspace-title">
                <div>
                    <p class="kit-eyebrow">{{ trans('admin/kits/general.template_label') }}</p>
                    <h2 id="kit-workspace-title">{{ trans('admin/kits/general.workspace_title') }}</h2>
                    <p>{{ trans('admin/kits/general.workspace_help') }}</p>
                </div>
                <ol class="kit-process-guide">
                    <li><span aria-hidden="true">1</span>{{ trans('admin/kits/general.define_contents') }}</li>
                    <li><span aria-hidden="true">2</span>{{ trans('admin/kits/general.review_stock') }}</li>
                    <li><span aria-hidden="true">3</span>{{ trans('admin/kits/general.assign_person') }}</li>
                </ol>
            </section>

            <x-table
                :presenter="\App\Presenters\PredefinedKitPresenter::dataTableLayout()"
                :fixed_number="1"
                :fixed_right_number="2"
                buttons="kitButtons"
                :empty_message="trans('admin/kits/general.empty_list')"
                api_url="{{ route('api.kits.index') }}"
                export_filename="export-kits-{{ date('Y-m-d') }}"
            />
        </x-box>
    </x-container>
@stop
@section('moar_scripts')
@include ('partials.bootstrap-table', ['exportFile' => 'kits-export', 'search' => true])
@stop
