@php
    use App\Support\Money;
@endphp

<div class="gv-estimation-summary">
    <dl class="gv-estimation-summary-rows">
        @if ($hasItems)
            <div>
                <dt>{{ __('client.subtotal_items') }}</dt>
                <dd>{{ Money::format($breakdown['subtotal_items'], $currency) }}</dd>
            </div>
            <div>
                <dt>{{ __('client.discount_amount') }}</dt>
                <dd>{{ $breakdown['discount_amount'] > 0 ? Money::format(-$breakdown['discount_amount'], $currency) : Money::format(0, $currency) }}</dd>
            </div>
            <div>
                <dt>{{ __('client.tax_label', ['percent' => rtrim(rtrim(number_format($breakdown['tax_percent'], 2, '.', ''), '0'), '.')]) }}</dt>
                <dd>{{ Money::format($breakdown['tax_amount'], $currency) }}</dd>
            </div>
        @endif
        <div>
            <dt>{{ __('client.initial_amount') }}</dt>
            <dd>{{ Money::format($breakdown['initial_amount'], $currency) }}</dd>
        </div>
        @if ($approvedAddendums !== 0)
            <div>
                <dt>{{ __('client.approved_addendums') }}</dt>
                <dd>{{ Money::format($approvedAddendums, $currency, signed: true) }}</dd>
            </div>
        @endif
        <div class="gv-estimation-summary-total">
            <dt>{{ __('client.active_total_amount') }}</dt>
            <dd>{{ Money::format($activeTotal, $currency) }}</dd>
        </div>
    </dl>
</div>
