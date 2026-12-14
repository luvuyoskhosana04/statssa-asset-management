@php
    $max = max(0, ...array_column($chartRows, 1));
    $power = 10 ** floor(log10(max(1, $max / 4)));
    $step = $compactAxis ? max(1, ceil($max / (4 * $power)) * $power) : max(5, ceil($max / 20) * 5);
@endphp
<div class="rf-status-bars" role="group" aria-label="{{ $chartLabel }}">
    <ul class="rf-status-bar-rows">
        @foreach ($chartRows as [$name, $value, $figure, $context, $detail])
            <li>
                <button type="button" class="rf-status-bar-row rf-status-point" aria-expanded="false" aria-label="{{ $name }}. {{ $detail }}">
                    <span class="rf-status-bar-name">{{ $name }}</span>
                    <span class="rf-track" aria-hidden="true">
                        <span class="rf-status-bar-fill" style="--fraction:{{ max(0, $value ?? 0) / (4 * $step) * 100 }}%"></span>
                    </span>
                    <span class="rf-status-bar-value"><strong>{{ $figure }}</strong> <small>{{ $context }}</small></span>
                    <span class="rf-status-bar-tip" aria-hidden="true">{{ $detail }}</span>
                </button>
            </li>
        @endforeach
    </ul>
    <div class="rf-status-bar-scale" aria-hidden="true">
        <div>
            @for ($tick = 0; $tick <= 4; $tick++)
                <span style="--tick:{{ $tick * 25 }}%">{{ $compactAxis ? \Illuminate\Support\Number::abbreviate($tick * $step, maxPrecision: 1) : number_format($tick * $step) }}</span>
            @endfor
        </div>
    </div>
</div>
<details class="rf-status-bar-data">
    <summary>{{ trans('presentation.chart_cost_data_table') }}</summary>
    <div class="table-responsive">
        <table class="table table-striped" aria-label="{{ $chartLabel }}">
            <thead><tr>
                @foreach ($chartColumns as $heading)<th scope="col">{{ $heading }}</th>@endforeach
            </tr></thead>
            <tbody>
                @foreach ($chartRows as [$name, , $figure, $context])
                    <tr><th scope="row">{{ $name }}</th><td>{{ $figure }}</td><td>{{ $context }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
