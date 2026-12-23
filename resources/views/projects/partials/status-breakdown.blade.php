@php
    $stageTotal = array_sum($stages);
    $start = 0;
    $segments = [];
    foreach ($stages as $stage => $count) {
        if ($count && $stageTotal) {
            $end = $start + 100 * $count / $stageTotal;
            $segments[] = 'var(--project-stage-'.$stage.') '.$start.'% '.$end.'%';
            $start = $end;
        }
    }
@endphp
<div class="project-status-breakdown">
    <div class="project-status-ring" @if($segments) style="background:conic-gradient({{ implode(', ', $segments) }})" @endif aria-hidden="true">
        <div><strong>{{ number_format($stageTotal) }}</strong><small>{{ trans('projects.assets') }}</small></div>
    </div>
    <dl class="project-metric-list analytics-stage-list">
        @foreach ($stages as $stage => $count)
            <div>
                <dt>
                    <span class="analytics-stage-dot analytics-stage-{{ $stage }}" aria-hidden="true"></span>
                    <span>{{ $stageLabels[$stage] ?? trans('projects.analytics_stage_'.$stage) }}</span>
                </dt>
                <dd>{{ number_format($count) }} <small>{{ $stageTotal ? number_format($count / $stageTotal * 100, 1) : 0 }}%</small></dd>
            </div>
        @endforeach
    </dl>
</div>
