@extends('layouts/default')
{{-- Page title --}}
@section('title')

    @if (request('offboarding') === 'upcoming')
        {{ trans('presentation.chart_offboarding') }}
    @elseif (request('status')=='deleted')
        {{ trans('general.deleted') }}
    @elseif (request('admins')=='true')
        {{ trans('general.show_admins') }}
    @elseif (request('superadmins')=='true')
        {{ trans('general.show_superadmins') }}
    @else
        {{ trans('general.current') }}
    @endif
    @unless (request('offboarding') === 'upcoming')
        {{ trans('general.users') }}
    @endunless
    @parent

@stop

@section('header_right')

    {{-- LDAP sync surfaces users from across the entire directory
         regardless of company scoping, so the button is superuser-only
         to match LDAPImportController's authorization. --}}
    @if (auth()->user()?->isSuperUser() && $snipeSettings->ldap_enabled == 1)
        <a href="{{ route('ldap/user') }}" class="btn btn-theme pull-right"><i class="fas fa-sitemap"></i> {{trans('general.ldap_sync')}}</a>
    @endif
@stop

{{-- Page content --}}
@section('content')
    <x-container>
        <x-box name="users" class="record-list" sr_only_title>
            @php
                $upcomingOffboarding = request('offboarding') === 'upcoming';
                $offboardingFields = ['end_date'];
                foreach ([
                    'assets_count' => \App\Models\Asset::class,
                    'accessories_count' => \App\Models\Accessory::class,
                    'licenses_count' => \App\Models\License::class,
                ] as $column => $model) {
                    if (Gate::allows('view', $model)) {
                        $offboardingFields[] = $column;
                    }
                }
            @endphp
            <x-table.users
                :presenter="\App\Presenters\UserPresenter::dataTableLayout($upcomingOffboarding ? $offboardingFields : [])"
                :cookie_id="$upcomingOffboarding ? 'upcomingOffboardingListingTable' : null"
                :route="route('api.users.index',
                [
                    'offboarding' => $upcomingOffboarding ? 'upcoming' : null,
                    'status' => is_scalar(request('status')) ? request('status') : null,
                    'deleted'=> (request('status')=='deleted') ? 'true' : 'false',
                    'company_id' => is_scalar(request('company_id')) ? request('company_id') : null,
                    'manager_id' => is_scalar(request('manager_id')) ? request('manager_id') : null,
                    'admins' => is_scalar(request('admins')) ? request('admins') : null,
                    'superadmins' => is_scalar(request('superadmins')) ? request('superadmins') : null,
                    'activated' => is_scalar(request('activated')) ? request('activated') : null,
               ])"/>
        </x-box>
        <x-shiftclick/>
    </x-container>


@stop

@section('moar_scripts')

    @include ('partials.bootstrap-table')

@stop
