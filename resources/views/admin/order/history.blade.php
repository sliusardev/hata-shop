{{-- What happened to the order. Receives $record, an Order. --}}
<ul class="space-y-2" data-test="order-history">
    @foreach ($record?->events ?? [] as $event)
        <li class="flex justify-between gap-4">
            <flux:text>{{ __("hata-shop::orders.history.{$event->type}") }}</flux:text>
            <flux:text class="whitespace-nowrap">{{ $event->created_at?->tz(config('hata.panel.timezone'))->isoFormat('lll') }}</flux:text>
        </li>
    @endforeach
</ul>
