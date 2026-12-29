{{-- The order's status, and beside a new one that looks like a robot's, that it does. Receives $record, an Order. --}}
<span class="flex flex-wrap items-center gap-1">
    <flux:badge size="sm" :color="$record->status->color()">{{ $record->status->label() }}</flux:badge>
    @if ($record->looksLikeSpam())
        <flux:badge size="sm" color="red" icon="exclamation-triangle" data-test="order-suspect">{{ __('hata-shop::orders.suspect') }}</flux:badge>
    @endif
    @if ($money = app(HataShop\Payment\OrderPayments::class)->state($record))
        <flux:badge size="sm" :color="$money->color()" data-test="order-money-state">{{ $money->label() }}</flux:badge>
    @endif
</span>
