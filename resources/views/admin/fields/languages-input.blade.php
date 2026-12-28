{{-- A text per content language (HataShop\Forms\LanguagesInput). Receives $field, $model, $readOnly and $fieldLabel. --}}
@php($languages = app(Hata\Support\Localization\ContentLocales::class)->all())
<div class="space-y-4">
    @foreach ($languages as $language)
        <flux:input
            wire:key="{{ $model }}-{{ $language->code }}"
            wire:model="{{ $model }}.{{ $language->code }}"
            :label="count($languages) > 1 ? __('hata-shop::panel.in_language', ['label' => $fieldLabel ?? $field->labelText(), 'language' => $language->native]) : ($fieldLabel ?? $field->labelText())"
            :disabled="$readOnly"
            maxlength="100"
            lang="{{ $language->code }}"
        />
    @endforeach
    <flux:error :name="$model" />
    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif
</div>
