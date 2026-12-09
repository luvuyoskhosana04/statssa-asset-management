@php
    $segments = 14;
    $filledSegments = $segments * $gaugeShare;
@endphp
<figure class="rf-utilisation-gauge">
    <div class="rf-utilisation-interaction" @if (!($gaugeTooltipOnHover ?? true)) data-tooltip-on-hover="false" @endif>
        <button type="button" class="rf-utilisation-gauge-button" aria-expanded="false"
            aria-controls="{{ $gaugeId }}-tooltip" aria-describedby="{{ $gaugeId }}-tooltip"
            aria-label="{{ $gaugeLabel }}: {{ $gaugeValue }}">
            <svg viewBox="0 0 240 132" style="--gauge-partial:url(#{{ $gaugeId }}-partial)" aria-hidden="true">
                @for ($segment = 0; $segment < $segments; $segment++)
                    @php
                        $angle = -90 + ($segment + 0.5) * 180 / $segments;
                        $fill = max(0, min(1, $filledSegments - $segment));
                    @endphp
                    @if ($fill > 0 && $fill < 1)
                        <defs>
                            <linearGradient id="{{ $gaugeId }}-partial">
                                <stop class="rf-utilisation-stop-active" style="--segment-delay:{{ $segment * 55 }}ms" offset="{{ $fill }}" />
                                <stop class="rf-utilisation-stop-inactive" offset="{{ $fill }}" />
                            </linearGradient>
                        </defs>
                    @endif
                    <path @class(['rf-utilisation-segment', 'is-filled' => $fill >= 1, 'is-partial' => $fill > 0 && $fill < 1])
                        style="--segment-delay:{{ $segment * 55 }}ms" transform="rotate({{ $angle }} 120 122)"
                        d="M112 18 Q120 17 128 18 Q130 18 130 21 L127 46 Q127 49 124 49 H116 Q113 49 113 46 L110 21 Q110 18 112 18Z" />
                @endfor
                <text x="120" y="116" text-anchor="middle">{{ $gaugeValue }}</text>
            </svg>
        </button>
        <div class="rf-utilisation-tooltip" id="{{ $gaugeId }}-tooltip" role="tooltip">
            {{ $gaugeHelp }}
        </div>
    </div>
    @isset($gaugeCaption)<figcaption>{{ $gaugeCaption }}</figcaption>@endisset
</figure>
