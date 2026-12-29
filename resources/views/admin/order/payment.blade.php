{{-- Where the order's money stands. Receives $record, an Order whose money there is something to say of. --}}
@if ($record !== null)
    @php
        $payments = app(HataShop\Payment\OrderPayments::class);
        $state = $payments->state($record);
        $money = $payments->forBuyer($record);
        $viewer = auth()->user();
        $resource = app(Hata\Resources\Resources::class)->all()['payments'] ?? null;
        $latest = $record->payments->sortByDesc('id')->first();
    @endphp
    <div class="space-y-3" data-test="order-money">
        <flux:badge size="sm" :color="$state->color()">{{ $state->label() }}</flux:badge>
        <dl class="space-y-1">
            @if ($payments->held($record) > 0)
                <div class="flex justify-between gap-4"><dt><flux:text>{{ __('hata-shop::orders.money.held') }}</flux:text></dt><dd><flux:text>{{ $payments->money($record, $payments->held($record))->format() }}</flux:text></dd></div>
            @endif
            <div class="flex justify-between gap-4"><dt><flux:text>{{ __('hata-shop::orders.money.paid') }}</flux:text></dt><dd><flux:text>{{ $payments->money($record, $payments->paid($record))->format() }}</flux:text></dd></div>
            @if ($money['owed']->minor > 0)
                <div class="flex justify-between gap-4"><dt><flux:text>{{ __('hata-shop::orders.money.left') }}</flux:text></dt><dd><flux:text>{{ $money['owed']->format() }}</flux:text></dd></div>
            @endif
        </dl>
        @if ($money['url'] !== null)
            <flux:input size="sm" readonly copyable :value="$money['url']" :label="__('hata-shop::orders.money.link')" />
        @endif
        @if ($latest !== null && $resource !== null && $viewer instanceof Hata\Contracts\HataUser && $resource->allows('view', $viewer, $latest))
            <flux:text size="sm"><flux:link :href="$resource->getUrl('edit', ['record' => $latest->id])" wire:navigate>{{ __('hata-shop::orders.money.open') }}</flux:link></flux:text>
        @endif
    </div>
@endif
