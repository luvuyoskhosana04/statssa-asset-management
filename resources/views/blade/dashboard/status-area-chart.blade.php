@php
    $max = max(0, ...array_column($chartRows, 1));
    $power = 10 ** floor(log10(max(1, $max / 4)));
    $step = !empty($compactAxis) ? max(1, ceil($max / (4 * $power)) * $power) : max(1, ceil($max / 20) * 5);
    $percentageAxis = $percentageAxis ?? false;
    $width = $percentageAxis ? 850 : 600;
    $plotEnd = $width - 32;
    $firstX = $percentageAxis ? 66 : 96;
    $lastX = $percentageAxis ? $plotEnd - 20 : 510;
    $step = $percentageAxis ? 25 : $step;
    $baseline = 162;
    $plotHeight = 112;
    $spacing = ($lastX - $firstX) / max(1, count($chartRows) - 1);
    $futureX = isset($futureFrom) ? min($plotEnd, $firstX + ($futureFrom - .5) * $spacing) : $plotEnd;
    $tipWidth = !empty($compactAxis) ? 188 : 144;
    $hitWidth = min($spacing, !empty($compactAxis) ? 110 : 74);
    $points = [];
    $runs = [[]];
    foreach ($chartRows as $index => [, $value]) {
        $x = $firstX + $index * $spacing;
        $y = $baseline - $plotHeight * ($value ?? 0) / (4 * $step);
        $points[] = [$x, $y];
        if ($value === null) {
            $runs[] = [];
        } else {
            $runs[array_key_last($runs)][] = [$x, $y];
        }
    }
@endphp
<div class="rf-scroll" @if ($percentageAxis) tabindex="0" role="region" aria-label="{{ $chartLabel }}" @endif>
    <svg @class(['rf-status-chart', 'rf-utilisation-trend' => $percentageAxis]) viewBox="0 0 {{ $width }} 211" role="group" aria-label="{{ $chartLabel }}"
        style="--rf-area-fill:url(#{{ $chartId }}-area-fill)">
        <defs>
            <linearGradient id="{{ $chartId }}-area-fill" class="rf-status-gradient" x1="0%" x2="0%" y1="0%" y2="100%">
                <stop offset="0%" stop-opacity=".38" />
                <stop offset="100%" stop-opacity="0" />
            </linearGradient>
        </defs>
        @if ($futureX < $plotEnd)
            <rect class="rf-future" x="{{ $futureX }}" y="{{ $baseline - $plotHeight }}" width="{{ $plotEnd - $futureX }}" height="{{ $plotHeight }}" aria-hidden="true" />
        @endif
        @for ($tick = 0; $tick <= 4; $tick++)
            @php
                $tickY = $baseline - $tick * $plotHeight / 4;
                $tickValue = $tick * $step;
            @endphp
            <line class="rf-status-gridline" x1="46" x2="{{ $plotEnd }}" y1="{{ $tickY }}" y2="{{ $tickY }}" aria-hidden="true" />
            <text class="rf-status-axis" x="37" y="{{ $tickY + 4 }}" text-anchor="end" aria-hidden="true">{{ !empty($compactAxis) ? \Illuminate\Support\Number::abbreviate($tickValue, maxPrecision: 1) : number_format($tickValue) }}{{ $percentageAxis ? '%' : '' }}</text>
        @endfor
        @if ($plotEnd - $futureX > 80)
            <text class="rf-status-axis" x="{{ ($futureX + $plotEnd) / 2 }}" y="{{ $baseline - $plotHeight / 2 }}" text-anchor="middle">{{ $futureLabel }}</text>
        @endif
        @foreach ($runs as $run)
            @if ($percentageAxis && count($run) === 1)
                @php
                    [$x, $y] = $run[0];
                @endphp
                @if ($y < $baseline)
                    <g class="rf-utilisation-stem" aria-hidden="true">
                        <path class="rf-utilisation-stem-fill" d="M {{ $x }} {{ $y }} L {{ $x + 12 }} {{ $baseline }} H {{ $x - 12 }} Z" />
                        <line x1="{{ $x }}" x2="{{ $x }}" y1="{{ $y }}" y2="{{ $baseline }}" />
                    </g>
                @endif
            @endif
            @continue(count($run) < 2)
            @php
                $line = 'M '.implode(' ', $run[0]);
                foreach (array_slice($run, 1) as $index => [$x, $y]) {
                    [$previousX, $previousY] = $run[$index];
                    $middleX = ($previousX + $x) / 2;
                    $line .= " C $middleX $previousY $middleX $y $x $y";
                }
                $area = $line.' L '.end($run)[0].' '.$baseline.' H '.$run[0][0].' Z';
            @endphp
            <path class="rf-status-area" d="{{ $area }}" aria-hidden="true" />
            <path class="rf-status-line" d="{{ $line }}" pathLength="100" aria-hidden="true" />
        @endforeach
        @foreach ($chartRows as $index => [$name, $value, $figure, $context, $detail])
            @php
                [$x, $y] = $points[$index];
                $tipX = max(6, min($width - 6 - $tipWidth, $x - $tipWidth / 2));
            @endphp
            @if ($percentageAxis && $value === null)
                <text class="rf-status-axis" x="{{ $x }}" y="181" text-anchor="middle">{{ $name }}</text>
                @continue
            @endif
            <g class="rf-status-point" tabindex="0" role="button" aria-expanded="false" aria-label="{{ $name }}. {{ $detail }}">
                <rect class="rf-status-hitarea" x="{{ $x - $hitWidth / 2 }}" y="12" width="{{ $hitWidth }}" height="198" />
                @if ($value !== null)
                    <line class="rf-status-guide" x1="{{ $x }}" x2="{{ $x }}" y1="{{ $y - 8 }}" y2="{{ $baseline }}" aria-hidden="true" />
                    <circle class="rf-status-halo" cx="{{ $x }}" cy="{{ $y }}" r="17" aria-hidden="true" />
                    <circle class="rf-status-ring" cx="{{ $x }}" cy="{{ $y }}" r="10" aria-hidden="true" />
                    <circle class="rf-status-dot" cx="{{ $x }}" cy="{{ $y }}" r="4.5" />
                @endif
                <text class="rf-status-category" x="{{ $x }}" y="{{ $y - 13 }}" text-anchor="middle">{{ $percentageAxis ? $detail : $name }}</text>
                <text class="rf-status-count" x="{{ $x }}" y="181" text-anchor="middle">{{ $figure }}</text>
                @unless ($percentageAxis)
                    <text class="rf-status-axis" x="{{ $x }}" y="199" text-anchor="middle">{{ $context }}</text>
                @endunless
                <g class="rf-status-popup" transform="translate({{ $tipX }} {{ $y - 47 }})" aria-hidden="true">
                    <rect width="{{ $tipWidth }}" height="35" rx="13" />
                    <text x="{{ $tipWidth / 2 }}" y="14" text-anchor="middle">{{ $name }}</text>
                    <text x="{{ $tipWidth / 2 }}" y="27" text-anchor="middle">{{ $detail }}</text>
                </g>
            </g>
        @endforeach
    </svg>
</div>
