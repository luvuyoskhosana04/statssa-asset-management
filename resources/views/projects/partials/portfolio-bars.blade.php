@php($max = max([1, ...array_column($chartRows, $metric)]))
<ul class="project-bar-list">
    @forelse ($chartRows as $row)
        <li>
            @if (!empty($row['url']))<a href="{{ $row['url'] }}">{{ $row['name'] }}</a>@else<span>{{ $row['name'] }}</span>@endif
            <span class="project-bar-track" aria-hidden="true"><i style="width:{{ max(0, $row[$metric]) / $max * 100 }}%"></i></span>
            <strong>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($row[$metric] / 100, 2) }}</strong>
        </li>
    @empty
        <li class="project-bar-empty">{{ trans('projects.analytics_empty') }}</li>
    @endforelse
</ul>
