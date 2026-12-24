{{-- What was ordered, as it was then. Receives $record, an Order. --}}
@php($money = fn (string $amount): string => HataShop\Support\Money::fromDecimal($amount)->format())
<div class="divide-y divide-zinc-200 dark:divide-zinc-700" data-test="order-goods">
    @foreach ($record?->items ?? [] as $item)
        <div class="flex items-start justify-between gap-4 py-3 first:pt-0">
            <div class="min-w-0">
                @if ($item->url !== null)
                    <flux:link :href="$item->url" target="_blank">{{ $item->title }}</flux:link>
                @else
                    <flux:text class="font-medium">{{ $item->title }}</flux:text>
                @endif
                <flux:text size="sm">{{ implode(' · ', array_filter([$item->variant_name, $item->sku])) }}</flux:text>
                <flux:text size="sm">{{ $item->quantity }} × {{ $money($item->unit_price) }}</flux:text>
            </div>
            <flux:text class="font-medium whitespace-nowrap">{{ $money($item->total) }}</flux:text>
        </div>
    @endforeach
    <div class="flex justify-between gap-4 pt-3">
        <flux:heading>{{ __('hata-shop::orders.total') }}</flux:heading>
        <flux:heading class="whitespace-nowrap">{{ $record?->total()->format() }}</flux:heading>
    </div>
</div>
