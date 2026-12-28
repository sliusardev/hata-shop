{{-- The order at a glance: its state, what to pay, how much of what, where it goes; then what the buyer and the manager wrote. Receives $record, an Order. --}}
@if ($record !== null)
    @php
        $method = $record->deliveryMethod();
        $tiles = [
            ['name' => __('hata-shop::orders.summary.pay'), 'value' => $record->total()->format(), 'text' => $record->payment_method === null ? null : HataShop\Shop::paymentMethods()->labelOf($record->payment_method), 'test' => 'order-payment'],
            ['name' => __('hata-shop::orders.sections.goods'), 'value' => trans_choice('hata-shop::orders.summary.positions', $record->items->count()), 'text' => __('hata-shop::orders.summary.units', ['count' => $record->items->sum('quantity')]), 'test' => 'order-count'],
            ['name' => __('hata-shop::orders.summary.delivery'), 'value' => $record->delivery_method === null ? '—' : ($method?->label() ?? $record->delivery_method), 'text' => $record->delivery_method === null ? null : ($record->deliveryPlace() ?? __('hata-shop::orders.summary.no_place')), 'test' => 'order-delivery'],
        ];
    @endphp
    <div class="space-y-5" data-test="order-summary">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            @include('hata-shop::admin.order.status')
            <flux:text>{{ implode(' · ', array_filter([
                $record->created_at?->tz(config('hata.panel.timezone'))->isoFormat('LLL'),
                __("hata-shop::orders.source.{$record->source}"),
                strtoupper($record->locale),
            ])) }}</flux:text>
        </div>
        @if ($record->looksLikeSpam())
            <flux:callout color="red" icon="exclamation-triangle">
                <flux:callout.text>{{ __('hata-shop::orders.suspect_text') }}</flux:callout.text>
            </flux:callout>
        @endif
        <dl class="grid gap-3 sm:grid-cols-3">
            @foreach ($tiles as $tile)
                <div class="min-w-0 rounded-lg bg-zinc-50 p-4 dark:bg-white/5" data-test="{{ $tile['test'] }}">
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $tile['name'] }}</dt>
                    <dd class="mt-1">
                        <span @class(['block break-words font-semibold text-zinc-900 dark:text-white', 'text-2xl tabular-nums' => $loop->first, 'text-base' => ! $loop->first])>{{ $tile['value'] }}</span>
                        @if (filled($tile['text']))
                            <span class="mt-1 block break-words text-sm text-zinc-500 dark:text-zinc-400">{{ $tile['text'] }}</span>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
        @if ($record->comment !== null)
            <flux:callout color="amber" icon="chat-bubble-left" data-test="order-comment">
                <flux:callout.heading>{{ __('hata-shop::orders.comment') }}</flux:callout.heading>
                <flux:callout.text><span class="whitespace-pre-line">{{ $record->comment }}</span></flux:callout.text>
            </flux:callout>
        @endif
        @if ($record->manager_note !== null)
            <flux:callout color="sky" icon="pencil-square" data-test="order-note">
                <flux:callout.heading>{{ __('hata-shop::orders.note') }}</flux:callout.heading>
                <flux:callout.text><span class="whitespace-pre-line">{{ $record->manager_note }}</span></flux:callout.text>
            </flux:callout>
        @endif
    </div>
@endif
