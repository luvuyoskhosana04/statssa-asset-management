<div>
    <label for="project-list-status">{{ trans('general.status') }}</label>
    <select class="form-control" id="project-list-status" name="project_status" data-no-field-ui>
        <option value="">{{ trans('projects.all') }}</option>
        @foreach ($statuses as $status)<option value="{{ $status }}" @selected(($filters['project_status'] ?? null) === $status)>{{ trans('projects.'.$status) }}</option>@endforeach
    </select>
</div>
<div>
    <label for="project-list-office">{{ trans('general.location') }}</label>
    <select class="form-control" id="project-list-office" name="office" data-no-field-ui>
        <option value="">{{ trans('dashboard_reference.all_locations') }}</option>
        @foreach ($officeOptions as $id => $name)<option value="{{ $id }}" @selected(($filters['office'] ?? null) == $id)>{{ $name }}</option>@endforeach
    </select>
</div>
