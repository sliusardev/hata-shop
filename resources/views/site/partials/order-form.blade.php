{{--
    The buyer's form, of the checkout and of "Buy now". Receives $source (cart or quick) and $methods. A field's error goes
    into the element its data-shop-error names. The script sends it; the names are what the server takes.
--}}
<form class="shop-form" data-shop-form="{{ $source }}" novalidate>
    @foreach ([['name', 'text', 'name', true], ['phone', 'tel', 'tel', true], ['email', 'email', 'email', false]] as [$name, $type, $autocomplete, $required])
        <div class="shop-field">
            <label for="shop-{{ $source }}-{{ $name }}">{{ __("hata-shop::shop.checkout.{$name}") }} @unless ($required)<small>({{ __('hata-shop::shop.checkout.optional') }})</small>@endunless</label>
            <input id="shop-{{ $source }}-{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $autocomplete }}" maxlength="160" aria-describedby="shop-{{ $source }}-{{ $name }}-error" @if ($required) required @endif>
            <p class="shop-error" id="shop-{{ $source }}-{{ $name }}-error" data-shop-error="{{ $name }}"></p>
        </div>
    @endforeach

    @if ($methods !== [])
        <fieldset class="shop-delivery">
            <legend>{{ __('hata-shop::shop.checkout.delivery') }}@if (count($methods) === 1): {{ $methods[0]->label() }}@endif <small>({{ __('hata-shop::shop.checkout.optional') }})</small></legend>

            @foreach ($methods as $method)
                @if (count($methods) > 1)
                    <label class="shop-choice"><input type="radio" name="delivery_method" value="{{ $method->key }}" @checked($loop->first)> {{ $method->label() }}</label>
                @else
                    <input type="hidden" name="delivery_method" value="{{ $method->key }}">
                @endif
            @endforeach
            <p class="shop-error" data-shop-error="delivery_method"></p>

            @foreach ($methods as $method)
                <div data-shop-method="{{ $method->key }}" @if (! $loop->first) hidden @endif>
                    @foreach ($method->fields() as $field)
                        @php($id = "shop-{$source}-{$method->key}-{$field}")
                        <div class="shop-field">
                            <label for="{{ $id }}">{{ $method->fieldLabel($field) }}</label>
                            <input id="{{ $id }}" name="{{ $field }}" type="text" maxlength="300" autocomplete="off" aria-describedby="{{ $id }}-error" @if ($method->suggests($field)) data-shop-suggest="{{ $method->key }}/{{ $field }}" @endif>
                            <p class="shop-error" id="{{ $id }}-error" data-shop-error="delivery.{{ $field }}"></p>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </fieldset>
    @endif

    @php($payments = HataShop\Shop::paymentMethods()->enabled())
    @if ($payments !== [])
        <fieldset class="shop-delivery shop-payment">
            <legend>{{ __('hata-shop::shop.checkout.payment') }}</legend>

            @foreach ($payments as $payment)
                <div>
                    @if (count($payments) > 1)
                        <label class="shop-choice"><input type="radio" name="payment_method" value="{{ $payment->key }}" @checked($loop->first)> {{ $payment->label() }}</label>
                    @else
                        <input type="hidden" name="payment_method" value="{{ $payment->key }}">
                        <p class="shop-pay-name">{{ $payment->label() }}</p>
                    @endif
                    @if ($payment->instructions() !== '')
                        <p class="shop-pay-text">{{ $payment->instructions() }}</p>
                    @endif
                </div>
            @endforeach
            <p class="shop-error" data-shop-error="payment_method"></p>
        </fieldset>
    @endif

    <div class="shop-field">
        <label for="shop-{{ $source }}-comment">{{ __('hata-shop::shop.checkout.comment') }} <small>({{ __('hata-shop::shop.checkout.optional') }})</small></label>
        <textarea id="shop-{{ $source }}-comment" name="comment" rows="3" maxlength="2000" aria-describedby="shop-{{ $source }}-comment-error"></textarea>
        <p class="shop-error" id="shop-{{ $source }}-comment-error" data-shop-error="comment"></p>
    </div>

    <div hidden>
        <label for="shop-{{ $source }}-gotcha">{{ __('hata-shop::shop.checkout.trap') }}</label>
        <input id="shop-{{ $source }}-gotcha" name="_gotcha" type="text" tabindex="-1" autocomplete="off">
    </div>

    {{ HataShop\Shop::botCheck() }}
    <p class="shop-error" data-shop-error="_bot_check"></p>

    <p class="shop-status" data-shop-status role="alert"></p>
    <button type="submit" class="shop-button">{{ __('hata-shop::shop.checkout.submit') }}</button>
    @include('hata-shop::site.partials.terms')
    @include('hata-shop::site.partials.phones', ['label' => __('hata-shop::shop.checkout.call')])
</form>
