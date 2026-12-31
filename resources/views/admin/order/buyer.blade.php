{{-- Who ordered and where it goes. Receives $record, an Order. --}}
@if ($record !== null)
    @php
        $rows = array_filter([
            __('hata-shop::orders.export.phone') => $record->phone,
            __('hata-shop::orders.export.email') => $record->email,
            ...$record->deliveryRows(),
        ], filled(...));
        $users = $record->buyer === null ? null : app(Hata\Resources\Resources::class)->all()['users'] ?? null;
        $viewer = auth()->user();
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
        @if ($record->buyer !== null)
            <flux:text size="sm" data-test="order-account">
                @if ($users !== null && $viewer instanceof Hata\Contracts\HataUser && $users->allows('view', $viewer, $record->buyer))
                    <flux:link :href="$users->getUrl('edit', ['record' => $record->buyer->getKey()])" wire:navigate>{{ __('hata-shop::orders.has_account') }}</flux:link>
                @else
                    {{ __('hata-shop::orders.has_account') }}
                @endif
            </flux:text>
        @endif
        <dl class="space-y-3">
            @foreach ($rows as $name => $value)
                <div>
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $name }}</dt>
                    <dd class="text-sm break-words text-zinc-900 dark:text-white">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($record->terms_accepted_at !== null)
            <flux:text size="sm" data-test="order-terms">{{ __('hata-shop::orders.terms_accepted') }}: {{ $record->terms_accepted_at->tz(config('hata.panel.timezone'))->isoFormat('lll') }}</flux:text>
        @endif
    </div>
@endif
