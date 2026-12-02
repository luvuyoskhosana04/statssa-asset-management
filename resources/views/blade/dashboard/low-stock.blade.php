<table
    data-cookie-id-table="dashboardLowStockReport"
    data-pagination="true"
    data-page-size="10"
    data-page-list="[10, 25, 50]"
    data-side-pagination="server"
    data-id-table="dashboardLowStockReport"
    data-sticky-header="false"
    data-search="false"
    data-show-columns="false"
    data-show-columns-toggle-all="false"
    data-show-fullscreen="false"
    data-show-print="false"
    data-show-refresh="false"
    data-show-export="false"
    data-empty-message="{{ trans('general.dashboard_low_stock_empty') }}"
    id="dashboardLowStockReport"
    class="table table-striped snipe-table snipe-table--sticky-right-1"
    data-url="{{ route('api.low-stock.index', ['below_minimum' => 1]) }}">
    <thead>
        <tr>
            <th scope="col" data-field="item" data-formatter="polymorphicItemFormatter">{{ trans('general.name') }}</th>
            <th scope="col" data-field="locations">{{ trans('general.locations') }}</th>
            <th scope="col" data-field="remaining" data-sortable="true" class="text-right">{{ trans('general.remaining') }}</th>
            <th scope="col" data-field="min_amt" data-sortable="true" data-formatter="minAmtFormatter" class="text-right">{{ trans('general.min_amt') }}</th>
        </tr>
    </thead>
</table>
