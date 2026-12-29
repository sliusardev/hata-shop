{{-- The plain text of both letters. Printed raw: it is not HTML. --}}
{!! $subject !!}

{!! $intro !!}

@foreach ($items as $item)
- {!! $item->title !!} {!! $item->variant_name !!}: {{ $item->quantity }} × {!! $item->unitPrice()->format() !!} = {!! $item->total()->format() !!}
@endforeach

{!! __('hata-shop::shop.letter.total') !!}: {!! $order->total()->format() !!}
@if ($delivery !== null)
{!! __('hata-shop::shop.letter.delivery') !!}: {!! $delivery !!}
@endif
@if ($payment !== null)
{!! __('hata-shop::shop.letter.payment') !!}: {!! $payment !!}
@if (($toBuyer ?? false) && $instructions !== '')
{!! $instructions !!}
@endif
@endif
@if (($toBuyer ?? false) && $payUrl !== null)

{!! __('hata-shop::shop.payment.online.pay') !!}: {!! $payUrl !!}
@endif
@unless ($toBuyer ?? false)

{!! $order->name !!}, {!! $order->phone !!}
@if ($order->email !== null)
{!! $order->email !!}
@endif
@if ($order->comment !== null)
{!! $order->comment !!}
@endif
@if ($url !== null)

{!! $url !!}
@endif
@endunless

{!! $outro !!}
@foreach ($toBuyer ?? false ? $phones : [] as $phone)
{!! $phone !!}
@endforeach
