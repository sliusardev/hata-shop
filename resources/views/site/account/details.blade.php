{{--
    The buyer's details: four forms, each with its own errors (a bag of the form's name) and its own button. They work without a
    script. Receives $user, $customer, $methods (the delivery methods offered), $ordersUrl and $detailsUrl. Makes no query. A theme's
    own: shop/account/details.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@php
    $action = fn (string $form): string => route("hata-shop.account.{$form}", ['locale' => app()->getLocale()]);
    $failed = $errors->hasBag('details');
    // what was typed, only into the form that was refused
    $typed = fn (string $name, ?string $stored): string => (string) ($failed ? (is_string(old($name)) ? old($name) : '') : $stored);
    $method = $failed ? old('delivery_method') : $customer->deliveryMethod()?->key;
    $method = $method ?? (count($methods) === 1 ? $methods[0]->key : null);
@endphp

@section('page')
    <div class="shop shop-narrow">
        <h1 class="shop-title">{{ __('hata-shop::shop.account.details') }}</h1>
        @include('hata-shop::site.partials.account-nav', ['current' => 'details'])

        @if (in_array(session('shop-account'), ['details', 'email', 'password'], true))
            <p class="shop-status" role="status">{{ __('hata-shop::shop.account.saved.'.session('shop-account')) }}</p>
        @endif

        <form class="shop-form shop-order-part" id="shop-account-details" method="POST" action="{{ $action('details') }}" data-shop-details>
            @csrf
            <h2>{{ __('hata-shop::shop.account.contacts') }}</h2>
            <p class="shop-muted">{{ __('hata-shop::shop.account.contacts_note') }}</p>
            @include('hata-shop::site.partials.account-field', ['form' => 'details', 'name' => 'name', 'label' => __('hata-shop::shop.checkout.name'), 'value' => $typed('name', $user->name), 'autocomplete' => 'name', 'max' => 120, 'required' => true])
            @include('hata-shop::site.partials.account-field', ['form' => 'details', 'name' => 'phone', 'type' => 'tel', 'label' => __('hata-shop::shop.checkout.phone'), 'value' => $typed('phone', $customer->phone), 'autocomplete' => 'tel'])

            @if ($methods !== [])
                <fieldset class="shop-delivery">
                    <legend>{{ __('hata-shop::shop.checkout.delivery') }}@if (count($methods) === 1): {{ $methods[0]->label() }}@endif</legend>
                    @foreach ($methods as $offered)
                        @if (count($methods) > 1)
                            <label class="shop-choice"><input type="radio" name="delivery_method" value="{{ $offered->key }}" @checked($offered->key === $method)> {{ $offered->label() }}</label>
                        @else
                            <input type="hidden" name="delivery_method" value="{{ $offered->key }}">
                        @endif
                    @endforeach
                    @error('delivery_method', 'details')
                        <p class="shop-error">{{ $message }}</p>
                    @enderror
                    @foreach ($methods as $offered)
                        <div data-shop-method="{{ $offered->key }}" role="group" aria-label="{{ $offered->label() }}">
                            @foreach ($offered->fields() as $field)
                                @include('hata-shop::site.partials.account-field', [
                                    'form' => 'details', 'name' => "delivery[{$offered->key}][{$field}]", 'key' => "delivery.{$offered->key}.{$field}", 'label' => $offered->fieldLabel($field), 'autocomplete' => 'off', 'max' => 300,
                                    'value' => $typed("delivery.{$offered->key}.{$field}", $offered->key === $customer->delivery_method ? $customer->delivery[$field] ?? null : null),
                                    'suggest' => $offered->suggests($field) ? "{$offered->key}/{$field}" : null,
                                ])
                            @endforeach
                        </div>
                    @endforeach
                </fieldset>
            @endif
            <button type="submit" class="shop-button">{{ __('hata-shop::shop.account.save') }}</button>
        </form>

        <form class="shop-form shop-order-part" id="shop-account-email" method="POST" action="{{ $action('email') }}">
            @csrf
            <h2>{{ __('hata-shop::shop.account.email') }}</h2>
            <p class="shop-muted">{{ __('hata-shop::shop.account.email_note') }}</p>
            @include('hata-shop::site.partials.account-field', ['form' => 'email', 'name' => 'email', 'type' => 'email', 'label' => __('hata-shop::shop.checkout.email'), 'value' => $errors->hasBag('email') && is_string(old('email')) ? old('email') : $user->email, 'autocomplete' => 'email', 'max' => 255, 'required' => true])
            @include('hata-shop::site.partials.account-field', ['form' => 'email', 'name' => 'current_password', 'type' => 'password', 'label' => __('hata-shop::shop.account.current'), 'autocomplete' => 'current-password', 'required' => true])
            <button type="submit" class="shop-button">{{ __('hata-shop::shop.account.save') }}</button>
        </form>

        <form class="shop-form shop-order-part" id="shop-account-password" method="POST" action="{{ $action('password') }}">
            @csrf
            <h2>{{ __('hata-shop::shop.account.password') }}</h2>
            @foreach ([['current_password', 'current', 'current-password'], ['password', 'new_password', 'new-password'], ['password_confirmation', 'repeat', 'new-password']] as [$name, $label, $autocomplete])
                @include('hata-shop::site.partials.account-field', ['form' => 'password', 'name' => $name, 'type' => 'password', 'label' => __("hata-shop::shop.account.{$label}"), 'autocomplete' => $autocomplete, 'required' => true])
            @endforeach
            <button type="submit" class="shop-button">{{ __('hata-shop::shop.account.save') }}</button>
        </form>

        <details class="shop-order-part shop-account-delete" @if ($errors->hasBag('delete')) open @endif>
            <summary>{{ __('hata-shop::shop.account.delete') }}</summary>
            <form class="shop-form" id="shop-account-delete" method="POST" action="{{ $action('delete') }}">
                @csrf
                <p class="shop-muted">{{ __('hata-shop::shop.account.delete_note') }}</p>
                @include('hata-shop::site.partials.account-field', ['form' => 'delete', 'name' => 'current_password', 'type' => 'password', 'label' => __('hata-shop::shop.account.current'), 'autocomplete' => 'current-password', 'required' => true])
                <button type="submit" class="shop-button shop-button-danger">{{ __('hata-shop::shop.account.delete') }}</button>
            </form>
        </details>
    </div>
@endsection
