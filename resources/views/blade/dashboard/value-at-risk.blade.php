@php
    $riskValues = array_filter(array_column($risk, 1), fn ($value) => $value !== null);
    $riskRows = array_map(function ($index, $row) use ($copy, $money, $riskUnavailable) {
        [$count, $amount] = $row;
        $figure = $amount === null ? '–' : $money($amount);
        $assetCount = trans_choice('dashboard_reference.risk_asset_count', $count, ['count' => number_format($count)]);

        return [$copy['risk_rows'][$index], $amount, $figure, $assetCount, ($amount === null ? $riskUnavailable : $figure).' · '.$assetCount];
    }, array_keys($risk), $risk);
@endphp
<article class="rf-card rf-pad">
    <div class="rf-card-heading">
        <h3>{{ $copy['risk'] }}</h3>
        <strong>{{ $riskValues ? $money(array_sum($riskValues)) : '–' }}</strong>
    </div>
    <p class="rf-note">{{ trans('dashboard_reference.recorded_cost', ['currency' => $live['currency'] ?? 'ZAR']) }}</p>
    @include('blade.dashboard.status-bar-chart', [
        'chartLabel' => $copy['risk'],
        'chartColumns' => [trans('general.status'), $copy['value'], trans('general.assets')],
        'chartRows' => $riskRows,
        'compactAxis' => true,
    ])
    @if ($live)<p class="rf-note">{{ $copy['risk_method'] }} @if (!$riskValues){{ $riskUnavailable }}@endif</p>@endif
</article>
