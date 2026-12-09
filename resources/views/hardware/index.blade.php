@extends('layouts/default')

@section('title0')

  @php
      $requestStatusType = request()->input('status_type');
      $requestOrderNumber = request()->input('order_number');
      $requestCompanyId = request()->input('company_id');
      $requestStatusTypeId = request()->input('status_id');
      $statusLabel = request()->query('status_label');
      $statusLabel = is_string($statusLabel) ? $statusLabel : null;
      $statusLabelTitle = trans('presentation.asset_nav_workflow')[$statusLabel] ?? $statusLabel;
      $requestPastEol = request()->boolean('past_eol');
      $requestColumnFilters = request()->query('column_filters');
      $requestCategoryId = filter_var(request()->query('category_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      $requestLocationId = filter_var(request()->query('location_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      $dashboardInventory = request()->query('dashboard_inventory');
      $chartGroup = request()->query('chart_group');
      $chartValue = request()->query('chart_value');
      $chartCurrency = request()->query('chart_currency');
      $isChartValue = is_string($chartCurrency) && $chartCurrency !== '';
      $chartFields = match ($chartGroup) {
          'status' => ['status'],
          'category' => ['category'],
          'location', 'province' => ['location'],
          'manufacturer' => ['manufacturer'],
          'department' => $isChartValue && Gate::allows('view', \App\Models\User::class) ? ['dashboard_department'] : [],
          default => [],
      };
      if ($isChartValue) {
          $chartFields[] = 'dashboard_recorded_value';
      }
      $attentionTitle = match ($requestStatusType) {
          'ReturnsDue' => trans('presentation.attention_returns_title'),
          'ReturnsOverdue' => trans('presentation.attention_overdue_title'),
          'ExpiringWarranties' => trans('presentation.attention_warranties_title'),
          default => null,
      };
  @endphp

  @if (is_scalar($requestCompanyId) && ($company instanceof \App\Models\Company))
    {{ $company->name }}
  @endif



  @if ($attentionTitle)
    {{ $attentionTitle }}
  @elseif ($statusLabelTitle)
    {{ $statusLabelTitle }}
  @elseif ($requestStatusType)
      @if ($requestStatusType=='Pending')
    {{ trans('general.pending') }}
      @elseif ($requestStatusType=='RTD')
    {{ trans('general.ready_to_deploy') }}
      @elseif ($requestStatusType=='Deployed')
    {{ trans('general.deployed') }}
      @elseif ($requestStatusType=='Undeployable')
    {{ trans('general.undeployable') }}
      @elseif ($requestStatusType=='Deployable')
    {{ trans('general.deployed') }}
      @elseif ($requestStatusType=='Requestable')
    {{ trans('admin/hardware/general.requestable') }}
      @elseif ($requestStatusType=='ActiveCheckedOut')
    {{ trans('presentation.chart_checked_out_asset_prefix') }}
      @elseif ($requestStatusType=='AvailableForDeployment')
    {{ trans('presentation.chart_available') }}
      @elseif ($requestStatusType=='Active')
    {{ trans('presentation.chart_active_asset_prefix') }}
      @elseif ($requestStatusType=='Archived')
    {{ trans('general.archived') }}
      @elseif ($requestStatusType=='Deleted')
    {{ ucfirst(trans('general.deleted')) }}
      @elseif ($requestStatusType=='byod')
    {{ strtoupper(trans('general.byod')) }}
      @endif
  @else
    {{ trans('general.all') }}
  @endif
  @unless ($attentionTitle)
    {{ trans('general.assets') }}
  @endunless

  @if (in_array($dashboardInventory, ['ready', 'receipt', 'transit', 'out'], true))
    · {{ trans('dashboard_reference.live_filter_'.$dashboardInventory) }}
  @elseif ($chartGroup === 'status' && is_string($chartValue))
    · {{ $chartValue }}
  @elseif ($isChartValue)
    · {{ \App\Helpers\Helper::currencyDisplayLabel($chartCurrency) }}
  @endif

  @if (Request::has('order_number') && is_scalar($requestOrderNumber))
    : Order #{{ strval($requestOrderNumber) }}
  @endif
@stop

{{-- Page title --}}
@section('title')
@yield('title0')  @parent
@stop


{{-- Page content --}}
@section('content')
    <x-container>
        <x-box name="assets" sr_only_title>
            <x-table.assets
                :route="route('api.assets.index', array(
                    'status_type' => is_scalar($requestStatusType) ? $requestStatusType : null,
                    'order_number' => is_scalar($requestOrderNumber) ? strval($requestOrderNumber) : null,
                    'company_id' => is_scalar($requestCompanyId) ? $requestCompanyId : null,
                    'status_id' => is_scalar($requestStatusTypeId) ? $requestStatusTypeId : null,
                    'status_label' => $statusLabel,
                    'past_eol' => $requestPastEol ? 1 : null,
                    'column_filters' => is_string($requestColumnFilters) ? $requestColumnFilters : null,
                    'category_id' => $requestCategoryId ?: null,
                    'location_id' => $requestLocationId ?: null,
                    'dashboard_inventory' => is_string($dashboardInventory) ? $dashboardInventory : null,
                    'dashboard_warranty_months' => in_array(request()->query('dashboard_warranty_months'), ['6', '12'], true)
                        ? request()->query('dashboard_warranty_months') : null,
                    'chart_group' => is_string($chartGroup) ? $chartGroup : null,
                    'chart_value' => is_string($chartValue) ? $chartValue : null,
                    'chart_currency' => $isChartValue ? $chartCurrency : null,
                ))"
                :status_type="is_scalar($requestStatusType) ? $requestStatusType : null"
                :additional_visible_fields="$attentionTitle ? [$requestStatusType === 'ExpiringWarranties' ? 'warranty_expires' : 'expected_checkin'] : $chartFields"
                :cookie_id="$attentionTitle ? 'attention'.$requestStatusType.'ListingTable' : ($chartFields ? 'dashboardAssets'.ucfirst((string) $chartFields[0]).($isChartValue ? 'Value' : 'Count') : null)"
            />
        </x-box>
        <x-shiftclick/>
    </x-container>
@stop

@section('moar_scripts')
@include('partials.bootstrap-table')

@stop
