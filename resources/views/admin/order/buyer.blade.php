{{-- Who ordered and where it goes. Receives $record, an Order. --}}
@if ($record !== null)
    @php
        $method = $record->deliveryMethod();
        $rows = array_filter([
            __('hata-shop::orders.export.phone') => $record->phone,
            __('hata-shop::orders.export.email') => $record->email,
        ], filled(...));

        foreach ($record->delivery ?? [] as $field => $value) {
            $rows[$method !== null && in_array($field, $method->fields(), true) ? $method->fieldLabel($field) : $field] = $value;
        }
    @endphp
    <div class="space-y-4" data-test="order-buyer">
        @if (filled($record->name))
            <flux:heading size="lg" class="break-words">{{ $record->name }}</flux:heading>
        @endif
        @if (filled($record->phone) || $record->email !== null)
            <div class="flex flex-wrap gap-2">
                @if (filled($record->phone))
                    <flux:button size="sm" variant="primary" icon="phone" href="tel:{{ $record->phone }}">{{ __('hata-shop::orders.call') }}</flux:button>
                @endif
                @if ($record->email !== null)
                    <flux:button size="sm" icon="envelope" href="mailto:{{ $record->email }}">{{ __('hata-shop::orders.write') }}</flux:button>
                @endif
            </div>
        @endif
        <dl class="space-y-3">
            @foreach ($rows as $name => $value)
                <div>
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $name }}</dt>
                    <dd class="text-sm break-words text-zinc-900 dark:text-white">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
@endif
