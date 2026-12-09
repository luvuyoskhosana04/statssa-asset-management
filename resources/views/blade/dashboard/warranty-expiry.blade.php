@php
    $referenceWarranties = [
        ['Dec 2026', 18, 0], ['Jan 2027', 24, 0], ['Feb 2027', 12, 0],
        ['Mar 2027', 0, 16], ['Apr 2027', 0, 9], ['May 2027', 0, 11],
    ];
    $currentWarranties = $live['warranties'] ?? [];
    $showEmptySample = !$samplePlanning && $showSample
        && array_sum(array_column($currentWarranties, 1)) + array_sum(array_column($currentWarranties, 2)) === 0;
    $warranties = $samplePlanning || $showEmptySample ? $referenceWarranties : $currentWarranties;
    $warningTotal = array_sum(array_column($samplePlanning ? $warranties : $currentWarranties, 1));
    $warrantyPeak = max(0, ...array_map(fn ($row) => $row[1] + $row[2], $warranties));
    $warrantyStep = $warrantyPeak <= 3 ? 1 : ceil($warrantyPeak / 30) * 10;
    $warrantyMonths = $samplePlanning ? '6' : $live['warranty_months'];
@endphp
<article class="rf-card rf-pad rf-warranty" id="reference-warranty">
    <div class="rf-card-heading">
        <div>
            <h3 id="rf-warranty-title">{{ $copy['warranty_heading'] }}</h3>
            <p>{{ $copy['warranty_help'] }}</p>
        </div>
        <span @class(['rf-warranty-badge', 'has-expiring' => $warningTotal > 0])>
            @if ($warningTotal)<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>@endif
            {{ trans('dashboard_reference.warranty_warning', ['count' => number_format($warningTotal)]) }}
        </span>
    </div>
    @if (!$samplePlanning)
        <nav class="dashboard-jump-nav rf-warranty-nav" aria-label="{{ $copy['warranty_help'] }}">
            @foreach (['6', '12'] as $months)
                <a href="{{ $previewUrl('lifecycle', ['dashboard_warranty_months' => $months, 'measure' => $byValue ? 'value' : 'count'] + $timelineQuery + $currencyQuery) }}#reference-warranty"
                    @if ($months === $warrantyMonths) aria-current="page" @endif>
                    {{ trans('dashboard_reference.warranty_window', ['months' => $months]) }}
                </a>
            @endforeach
        </nav>
    @else
        <p class="rf-note">{{ trans('dashboard_reference.warranty_window', ['months' => $warrantyMonths]) }} · {{ $copy['sample'] }}</p>
    @endif
    @if ($showEmptySample)
        <p class="rf-note">{{ $copy['warranty_empty'] }}</p>
        <p class="rf-note rf-sample">{{ trans('dashboard_reference.warranty_empty_sample', ['count' => array_sum(array_column($referenceWarranties, 1))]) }}</p>
    @endif
    @if ($warrantyPeak)
        <div class="rf-scroll" tabindex="0" role="region" aria-labelledby="rf-warranty-title">
            <div class="rf-timeline-plot rf-lifecycle-plot rf-warranty-plot" style="--warranty-width:{{ count($warranties) * 65 }}px">
                <div class="rf-timeline-grid" aria-hidden="true">
                    @foreach ([3, 2, 1, 0] as $tick)
                        <div style="--tick:{{ 100 * $tick / 3 }}%"><span>{{ \Illuminate\Support\Number::abbreviate($tick * $warrantyStep, maxPrecision: 1) }}</span></div>
                    @endforeach
                </div>
                <ul class="rf-columns">
                    @foreach ($warranties as [$label, $soon, $later])
                        @php
                            $total = $soon + $later;
                            $detail = $label.' · '.number_format($total).' '.trans('general.assets').' · '.$copy['warranty_within'].': '.number_format($soon).' · '.$copy['warranty_later'].': '.number_format($later);
                        @endphp
                        <li style="--fraction:{{ 100 * $total / (3 * $warrantyStep) }}%">
                            <button type="button" class="rf-timeline-period" aria-pressed="false" aria-label="{{ $detail }}">
                                <span class="rf-timeline-column" aria-hidden="true">
                                    <strong class="rf-timeline-value">{{ number_format($total) }}</strong>
                                    @if ($total)
                                        <span class="rf-timeline-bar rf-warranty-stack">
                                            @if ($later)<span class="rf-ready" style="flex:{{ $later }}"></span>@endif
                                            @if ($soon)<span class="rf-deployed" style="flex:{{ $soon }}"></span>@endif
                                        </span>
                                    @endif
                                    <span class="rf-timeline-marker"></span>
                                    <span class="rf-timeline-badge">{{ $detail }}</span>
                                    <span class="rf-timeline-tip">{{ $detail }}</span>
                                </span>
                                <span aria-hidden="true">{{ $label }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
        <ul class="rf-legend rf-timeline-legend">
            <li><i class="rf-deployed" aria-hidden="true"></i>{{ $copy['warranty_within'] }}</li>
            <li><i class="rf-ready" aria-hidden="true"></i>{{ $copy['warranty_later'] }}</li>
        </ul>
    @else
        <p class="rf-note">{{ $copy['warranty_empty'] }}</p>
    @endif
    <div class="rf-card-heading rf-warranty-footer">
        <p class="rf-note">{{ $copy['warranty_note'] }}</p>
        <a href="{{ $assetUrl(['status_type' => 'ExpiringWarranties', 'dashboard_warranty_months' => $warrantyMonths]) }}">
            {{ $copy['warranty_link'] }} <span aria-hidden="true">↗</span>
            @if ($samplePlanning || $showEmptySample)<span class="sr-only">({{ $copy['current'] }})</span>@endif
        </a>
    </div>
</article>
