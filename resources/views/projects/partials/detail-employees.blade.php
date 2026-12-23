@if ($employee)
    @php
        $held = $assetDetails->only($project->assets->where('assigned_type', \App\Models\User::class)->where('assigned_to', $employee->id)->modelKeys());
        $values = $held->whereNotNull('value')->groupBy('currency')->map->sum('value');
        $today = today();
        $dueSoon = $held->filter(fn ($asset) => $asset['stage'] === 'issued' && $asset['due']?->betweenIncluded($today, $today->copy()->addDays(14)))->count();
    @endphp
    <section class="project-employee-summary">
        <div class="project-toolbar">
            <div><h3 class="project-section-title">{{ $employee->display_name }}</h3><p>{{ trans('projects.employee_project', ['project' => $project->name]) }}</p></div>
            <div class="project-actions">
                <a href="{{ route('projects.show', [$project, 'tab' => 'people']) }}">{{ trans('projects.people') }}</a>
                @if (! $employee->trashed())
                    @can('view', $employee)<a class="btn btn-default" href="{{ route('users.show', $employee) }}">{{ trans('projects.employee_profile') }}</a>@endcan
                @endif
            </div>
        </div>
        <p class="text-muted">{{ $employee->location?->name ?? trans('general.unassigned') }}</p>
        <dl class="project-overview">
            <div><dt>{{ trans('projects.purchase_value') }}</dt><dd>@forelse ($values as $currency => $cents)<div>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</div>@empty{{ trans('projects.not_recorded') }}@endforelse</dd></div>
            <div><dt>{{ trans('projects.items_held') }}</dt><dd>{{ number_format($held->count()) }}</dd></div>
            <div><dt>{{ trans('projects.due_within_14') }}</dt><dd>{{ number_format($dueSoon) }}</dd></div>
            <div><dt>{{ trans('projects.pending_acceptance') }}</dt><dd>{{ number_format($held->where('stage', 'awaiting')->count()) }}</dd></div>
            <div><dt>{{ trans('projects.declined_issues') }}</dt><dd>{{ number_format($employeeDeclines) }}</dd></div>
        </dl>
    </section>
@endif
<div class="table-responsive">
    <table class="table table-striped table-hover project-table">
        <thead><tr>
            <th scope="col">{{ trans('general.name') }} / {{ trans('general.employee_number') }}</th>
            <th scope="col">{{ trans('projects.office') }}</th>
            <th scope="col">{{ trans('projects.membership') }}</th>
            <th scope="col">{{ trans('projects.appointment') }}</th>
            <th scope="col">{{ trans('projects.employee_end') }}</th>
            <th scope="col" class="text-right">{{ trans('projects.items_held') }}</th>
            @if ($counts['accessories'] !== null)<th scope="col" class="text-right">{{ trans('projects.accessories') }}</th>@endif
            @can('view', \App\Models\Consumable::class)<th scope="col" class="text-right">{{ trans('general.consumables') }}</th>@endcan
            @can('view', \App\Models\Component::class)<th scope="col" class="text-right">{{ trans('general.components') }}</th>@endcan
            <th scope="col" class="text-right">{{ trans('projects.purchase_value') }}</th>
            <th scope="col">{{ trans('general.action') }}</th>
        </tr></thead>
        <tbody>
        @forelse ($members as $member)
            @php
                $memberAssets = $assetDetails->only($project->assets->where('assigned_type', \App\Models\User::class)->where('assigned_to', $member->id)->modelKeys());
                $memberValues = $memberAssets->whereNotNull('value')->groupBy('currency')->map->sum('value');
            @endphp
            <tr>
                <th scope="row"><a href="{{ route('projects.show', [$project, 'tab' => 'people', 'employee' => $member->id]) }}">{{ $member->display_name }}</a><small class="text-muted">{{ $member->employee_num ?: $member->username }}</small></th>
                <td>{{ $member->location?->name ?? trans('general.unassigned') }}</td>
                <td>
                    @if ($member->trashed())<span class="project-status">{{ trans('general.deleted') }}</span>@endif
                    {{ $member->pivot->created_at ? trans('projects.member_since', ['date' => $member->pivot->created_at->translatedFormat('d M Y')]) : trans('projects.not_recorded') }}
                </td>
                <td>{{ $member->jobtitle ?: trans('projects.not_recorded') }}</td>
                <td>{{ $member->end_date ? \Illuminate\Support\Carbon::parse($member->end_date)->translatedFormat('d M Y') : trans('projects.not_recorded') }}</td>
                <td class="text-right">{{ number_format($memberAssets->count()) }}</td>
                @if ($counts['accessories'] !== null)<td class="text-right">{{ trans('projects.not_recorded') }}</td>@endif
                @can('view', \App\Models\Consumable::class)<td class="text-right">{{ trans('projects.not_recorded') }}</td>@endcan
                @can('view', \App\Models\Component::class)<td class="text-right">{{ trans('projects.not_recorded') }}</td>@endcan
                <td class="text-right">@forelse ($memberValues as $currency => $cents)<div>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</div>@empty{{ trans('projects.not_recorded') }}@endforelse</td>
                <td><a href="{{ route('projects.show', [$project, 'tab' => 'people', 'employee' => $member->id]) }}">{{ trans('projects.employee_review') }}</a></td>
            </tr>
        @empty
            <tr><td colspan="{{ 8 + (int) ($counts['accessories'] !== null) + (int) Gate::allows('view', \App\Models\Consumable::class) + (int) Gate::allows('view', \App\Models\Component::class) }}" class="project-empty">{{ trans('projects.no_members') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $members->appends(['tab' => 'people'])->links() }}
