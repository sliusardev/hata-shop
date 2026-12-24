{{-- A new order for the team. Receives $order, $items, $delivery, and the words. --}}
@php($money = fn (string $amount): string => HataShop\Support\Money::fromDecimal($amount)->format())
<x-hata::mail.frame :heading="$subject">
    @if ($intro !== '')
        <p style="margin:0;white-space:pre-line;">{{ $intro }}</p>
    @endif
    <x-hata::mail.panel>
        <x-hata::mail.rows :rows="array_filter([
            __('hata-shop::shop.letter.total') => $order->total()->format(),
            __('hata-shop::shop.letter.delivery') => $delivery,
            __('hata-shop::shop.letter.payment') => $payment,
            __('hata-shop::shop.letter.source') => __('hata-shop::shop.letter.sources.'.$order->source).', '.strtoupper($order->locale),
            __('hata-shop::shop.letter.date') => $order->created_at?->tz(config('hata.panel.timezone'))->isoFormat('LLL'),
        ], filled(...))" />
    </x-hata::mail.panel>
    <x-hata::mail.button :url="'tel:'.$order->phone">{{ __('hata-shop::shop.letter.call') }} {{ $order->phone }}</x-hata::mail.button>
    @if ($order->email !== null)
        <x-hata::mail.button :url="'mailto:'.$order->email">{{ __('hata-shop::shop.letter.write') }}</x-hata::mail.button>
    @endif
    @if ($url !== null)
        <x-hata::mail.button :url="$url">{{ __('hata-shop::shop.letter.open') }}</x-hata::mail.button>
    @endif
    <x-hata::mail.panel>
        <x-hata::mail.rows :rows="array_filter([
            __('hata-shop::shop.letter.name') => $order->name,
            __('hata-shop::shop.letter.phone') => $order->phone,
            __('hata-shop::shop.letter.email') => $order->email,
            __('hata-shop::shop.letter.comment') => $order->comment,
        ], filled(...))" />
    </x-hata::mail.panel>
    @include('hata-shop::mail.goods')
    @if ($outro !== '')
        <p style="margin:20px 0 0;white-space:pre-line;">{{ $outro }}</p>
    @endif
</x-hata::mail.frame>
