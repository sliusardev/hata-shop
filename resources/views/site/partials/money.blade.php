{{-- Where the order's money stands, and "Pay" while there is a payment to pay. Receives $money, or null. --}}
@if (($money ?? null) !== null)
    <p class="shop-money">{{ __("hata-shop::shop.payment.state.{$money['state']->value}", ['sum' => $money['owed']->format()]) }}</p>
    @if ($money['url'] !== null)
        <p><a class="shop-button" href="{{ $money['url'] }}" rel="nofollow">{{ __('hata-shop::shop.payment.online.pay') }}</a></p>
    @endif
@endif
