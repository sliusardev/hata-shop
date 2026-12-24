{{-- When, from where and in which language. Receives $record, an Order. --}}
@if ($record !== null)
    <dl class="space-y-2" data-test="order-summary">
        @foreach ([
            __('hata-shop::orders.status_field') => $record->status->label(),
            __('hata-shop::orders.summary.placed') => $record->created_at?->tz(config('hata.panel.timezone'))->isoFormat('LLL'),
            __('hata-shop::orders.summary.source') => __("hata-shop::orders.source.{$record->source}"),
            __('hata-shop::orders.summary.language') => strtoupper($record->locale),
        ] as $name => $value)
            <div class="flex justify-between gap-4">
                <flux:text>{{ $name }}</flux:text>
                <flux:text class="text-right font-medium">{{ $value }}</flux:text>
            </div>
        @endforeach
    </dl>
@endif
