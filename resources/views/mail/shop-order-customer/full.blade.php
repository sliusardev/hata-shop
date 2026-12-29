{{-- The buyer's order. Receives $order, $items, $delivery, $phones, and the words. --}}
<x-hata::mail.frame :heading="$subject">
    @if ($intro !== '')
        <p style="margin:0;white-space:pre-line;">{{ $intro }}</p>
    @endif
    @include('hata-shop::mail.goods')
    @if ($delivery !== null)
        <x-hata::mail.panel>
            <x-hata::mail.rows :rows="[__('hata-shop::shop.letter.delivery') => $delivery]" />
        </x-hata::mail.panel>
    @endif
    @if ($payment !== null)
        <x-hata::mail.panel>
            <x-hata::mail.rows :rows="[__('hata-shop::shop.letter.payment') => $payment]" />
            @if ($instructions !== '')
                <p style="margin:8px 0 0;white-space:pre-line;">{{ $instructions }}</p>
            @endif
        </x-hata::mail.panel>
    @endif
    @if ($payUrl !== null)
        <x-hata::mail.button :url="$payUrl">{{ __('hata-shop::shop.payment.online.pay') }}</x-hata::mail.button>
    @endif
    @if ($outro !== '')
        <p style="margin:20px 0 0;white-space:pre-line;">{{ $outro }}</p>
    @endif
    @if ($phones !== [])
        <p style="margin:16px 0 0;">
            @foreach ($phones as $phone)
                <a href="tel:{{ preg_replace('/[^+\d]/', '', $phone) }}" style="color:#18181b;">{{ $phone }}</a><br>
            @endforeach
        </p>
    @endif
</x-hata::mail.frame>
