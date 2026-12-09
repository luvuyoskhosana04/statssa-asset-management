@extends('layouts/default')
@section('title', trans('demo.title'))
@section('content')
<section class="box box-default">
    <div class="box-header with-border"><h2 class="box-title">{{ trans('demo.title') }}</h2></div>
    <div class="box-body">
        <p>{{ trans('demo.acceptance_help') }}</p>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead><tr><th>{{ trans('demo.item') }}</th><th>{{ trans('demo.recipient') }}</th><th>{{ trans('demo.actions') }}</th></tr></thead>
                <tbody>
                @forelse($acceptances as $acceptance)
                    <tr><td>{{ $acceptance->checkoutable?->display_name ?? $acceptance->checkoutable_type }}<br><small>{{ $acceptance->checkoutable?->asset_tag }}</small></td>
                        <td>{{ $acceptance->assignedTo?->display_name }}</td>
                        <td><form method="post" action="{{ route('demo.acceptances.respond', $acceptance->id) }}">@csrf
                            <button class="btn btn-default" name="response" value="declined">{{ trans('demo.decline') }}</button>
                            <button class="btn btn-primary" name="response" value="accepted">{{ trans('demo.accept') }}</button>
                        </form></td></tr>
                @empty
                    <tr><td colspan="3">{{ trans('demo.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $acceptances->links() }}
    </div>
</section>
@stop
