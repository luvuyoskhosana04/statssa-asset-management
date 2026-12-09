@can('view', \App\Models\Location::class)
    @php
        $offices = \App\Support\OfficeFilter::offices(request());
        $currentOffice = \App\Support\OfficeFilter::selected(request());
        $myOffice = \App\Support\OfficeFilter::myOffice(request());
        $activeOfficeLabel = $currentOffice
            ? ($currentOffice->is($myOffice) ? trans('presentation.office_mine', ['office' => $currentOffice->name]) : $currentOffice->name)
            : trans('presentation.office_all');
        $officeHint = trans('presentation.office_change', ['office' => $activeOfficeLabel]);
    @endphp
    @if ($offices->isNotEmpty())
        <li class="header-office-slot">
            <details id="header-office-filter" class="header-office-filter">
                <summary title="{{ $officeHint }}" aria-label="{{ $officeHint }}">
                    <i class="far fa-building header-office-icon" aria-hidden="true"></i>
                    <span class="header-office-name">{{ $activeOfficeLabel }}</span>
                    <span class="caret" aria-hidden="true"></span>
                </summary>
                <form class="header-office-panel" method="post" action="{{ route('office-filter.update') }}" aria-label="{{ trans('presentation.office_label') }}">
                    @csrf
                    <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
                    <label for="header-office-search">{{ trans('presentation.office_search') }}</label>
                    <input type="search" id="header-office-search" class="form-control" autocomplete="off"
                           data-no-field-ui data-search-disclosure="off" aria-controls="header-office-choice">
                    <select name="office" id="header-office-choice" class="form-control" size="{{ min(6, $offices->count() + 1) }}"
                            data-no-field-ui aria-label="{{ trans('presentation.office_label') }}">
                        <option value="all" @selected(! $currentOffice)>{{ trans('presentation.office_all') }}</option>
                        @foreach ($offices as $office)
                            <option value="{{ $office->id }}" @selected($office->is($currentOffice))>
                                {{ $office->is($myOffice) ? trans('presentation.office_mine', ['office' => $office->name]) : $office->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="header-office-empty" role="status" hidden>{{ trans('presentation.office_no_matches') }}</p>
                    <div class="header-office-actions">
                        <button type="button" class="btn btn-default" id="header-office-clear">{{ trans('presentation.office_clear') }}</button>
                        <button type="submit" class="btn btn-primary">{{ trans('presentation.office_apply') }}</button>
                    </div>
                </form>
            </details>
        </li>
        @push('js')
            <script nonce="{{ csrf_token() }}">
                (() => {
                    const filter = document.getElementById('header-office-filter');
                    const search = document.getElementById('header-office-search');
                    const choice = document.getElementById('header-office-choice');
                    const clear = document.getElementById('header-office-clear');
                    const apply = filter.querySelector('[type="submit"]');
                    const empty = filter.querySelector('.header-office-empty');
                    const options = [...choice.options];

                    function updateResults() {
                        const query = search.value.trim().toLocaleLowerCase();
                        options.forEach(option => {
                            option.hidden = !option.text.trim().toLocaleLowerCase().includes(query);
                            option.disabled = option.hidden;
                        });
                        const hasResults = options.some(option => !option.hidden);
                        choice.hidden = !hasResults;
                        empty.hidden = hasResults;
                        apply.disabled = !choice.selectedOptions[0] || choice.selectedOptions[0].disabled;
                    }

                    search.addEventListener('input', updateResults);
                    search.addEventListener('keydown', event => {
                        if (!['Enter', 'ArrowDown'].includes(event.key)) return;
                        event.preventDefault();
                        if (!choice.hidden) choice.focus();
                    });
                    choice.addEventListener('change', updateResults);
                    clear.addEventListener('click', () => {
                        search.value = '';
                        choice.value = 'all';
                        updateResults();
                        search.focus();
                    });
                    document.addEventListener('click', event => {
                        if (!filter.contains(event.target)) filter.open = false;
                    });
                    filter.addEventListener('toggle', () => {
                        if (filter.open) search.focus();
                    });
                    filter.addEventListener('keydown', event => {
                        if (event.key !== 'Escape' || !filter.open) return;
                        filter.open = false;
                        filter.querySelector('summary').focus();
                    });
                })();
            </script>
        @endpush
    @endif
@endcan
