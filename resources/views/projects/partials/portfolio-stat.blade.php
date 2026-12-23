<section class="rf-card">
    <div class="rf-attention-body">
        <div class="rf-attention-heading">
            <h3>{{ $stat['label'] }}</h3>
            <x-icon :type="$stat['icon']" class="rf-attention-icon" />
        </div>
        <div class="rf-attention-metric">
            <strong class="rf-metric">@isset($stat['currency'])<span>{{ $stat['currency'] }}</span> @endisset{{ $stat['value'] }}</strong>
            @isset($stat['unit'])<small>{{ $stat['unit'] }}</small>@endisset
        </div>
        @isset($stat['help'])<p>{{ $stat['help'] }}</p>@endisset
        @isset($stat['amount'])<p><strong>{{ $stat['amount'] }}</strong></p>@endisset
    </div>
</section>
