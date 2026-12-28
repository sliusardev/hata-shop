{{--
    A field of a form of the buyer's account, with its error under it. Receives $form (the name of its error bag), $name, $label and
    $autocomplete; may receive $key (the error's, when it is not the name), $type, $value, $max, $required and $suggest.
--}}
@php
    $key ??= $name;
    $id = "shop-account-{$form}-".trim((string) preg_replace('/[^a-z0-9]+/', '-', $key), '-');
    $error = $errors->getBag($form)->first($key);
@endphp
<div class="shop-field">
    <label for="{{ $id }}">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" autocomplete="{{ $autocomplete }}" @isset($value) value="{{ $value }}" @endisset @isset($max) maxlength="{{ $max }}" @endisset @if ($required ?? false) required @endif @isset($suggest) data-shop-suggest="{{ $suggest }}" @endisset @if ($error !== '') aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
    @if ($error !== '')
        <p class="shop-error" id="{{ $id }}-error">{{ $error }}</p>
    @endif
</div>
