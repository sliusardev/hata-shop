{{-- What happened to the order. Receives $record, an Order. --}}
@php($events = $record?->events ?? collect())
@php($users = Hata\Hata::userModel()::query()->findMany($events->pluck('user_id')->filter()->unique())->keyBy('id'))
<ul class="space-y-2" data-test="order-history">
    @foreach ($events as $event)
        <li class="flex justify-between gap-4">
            <flux:text>
                @if ($event->type === HataShop\Models\OrderEvent::STATUS)
                    {{ HataShop\Enums\OrderStatus::tryFrom($event->data['to'] ?? '')?->label() }}
                @elseif ($event->type === HataShop\Models\OrderEvent::GOODS)
                    {{ __('hata-shop::orders.history.goods') }}
                    <span class="whitespace-nowrap">{{ HataShop\Support\Money::fromDecimal($event->data['total'] ?? '0', $record->currency)->format() }} → {{ HataShop\Support\Money::fromDecimal($event->data['new_total'] ?? '0', $record->currency)->format() }}</span>
                @elseif ($event->type === HataShop\Models\OrderEvent::MONEY)
                    @if ($event->data['released'] ?? false)
                        <span class="whitespace-nowrap">{{ __('hata-shop::orders.history.released') }}</span>
                    @endif
                    @foreach (['held', 'taken', 'refunded'] as $moved)
                        @if (($event->data[$moved] ?? 0) > 0)
                            <span class="whitespace-nowrap">{{ __("hata-shop::orders.history.{$moved}", ['sum' => Hata\Payments\Currency::format($event->data[$moved], $record->currency, app()->getLocale())]) }}</span>
                        @endif
                    @endforeach
                @else
                    {{ __("hata-shop::orders.history.{$event->type}") }}
                @endif
                @if ($users->has($event->user_id))
                    <span class="text-zinc-500 dark:text-zinc-400">· {{ $users[$event->user_id]->name }}</span>
                @endif
            </flux:text>
            <flux:text class="whitespace-nowrap">{{ $event->created_at?->tz(config('hata.panel.timezone'))->isoFormat('lll') }}</flux:text>
        </li>
    @endforeach
</ul>
