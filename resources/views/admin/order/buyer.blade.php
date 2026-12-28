{{-- Who ordered and where it goes. Receives $record, an Order. --}}
@php($method = $record?->delivery_method === null ? null : HataShop\Shop::deliveryMethods()->find($record->delivery_method))
<div class="space-y-4" data-test="order-buyer">
    <div>
        <flux:heading>{{ $record?->name }}</flux:heading>
        <flux:text>{{ $record?->phone }}</flux:text>
        @if ($record?->email !== null)
            <flux:text class="break-all">{{ $record->email }}</flux:text>
        @endif
    </div>
    <div class="flex flex-wrap gap-2">
        @if (filled($record?->phone))
            <flux:button size="sm" icon="phone" href="tel:{{ $record->phone }}">{{ __('hata-shop::orders.call') }}</flux:button>
        @endif
        @if ($record?->email !== null)
            <flux:button size="sm" icon="envelope" href="mailto:{{ $record->email }}">{{ __('hata-shop::orders.write') }}</flux:button>
        @endif
    </div>
    @if ($record?->delivery_method !== null)
        {{-- the summary starts with the method's name --}}
        <flux:text class="font-medium">{{ $method?->summary($record->delivery ?? []) ?? implode(': ', array_filter([$record->delivery_method, implode(', ', $record->delivery ?? [])])) }}</flux:text>
    @endif
    @if ($record?->payment_method !== null)
        <flux:text data-test="order-payment">{{ __('hata-shop::orders.payment') }}: <span class="font-medium">{{ HataShop\Shop::paymentMethods()->labelOf($record->payment_method) }}</span></flux:text>
    @endif
    @if ($record?->comment !== null)
        <div>
            <flux:heading size="sm">{{ __('hata-shop::orders.comment') }}</flux:heading>
            <flux:text class="whitespace-pre-line">{{ $record->comment }}</flux:text>
        </div>
    @endif
    @if ($record?->manager_note !== null)
        <flux:callout color="amber" icon="pencil-square" data-test="order-note">
            <flux:callout.heading>{{ __('hata-shop::orders.note') }}</flux:callout.heading>
            <flux:callout.text><span class="whitespace-pre-line">{{ $record->manager_note }}</span></flux:callout.text>
        </flux:callout>
    @endif
</div>
