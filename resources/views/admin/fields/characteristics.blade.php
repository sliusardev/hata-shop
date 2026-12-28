{{--
    The characteristics of a product or of a variant's row (HataShop\Forms\CharacteristicsField), those of the category
    chosen in the form. Receives $field, $model and $readOnly; each value is at $model.<name>, drawn by Hata's own inputs.
--}}
@php($inputs = $field->inputs(data_get($this, 'data.category_id')))
@if ($inputs !== [])
    <div @class(['grid gap-3 @[22rem]:grid-cols-2 @[33rem]:grid-cols-3 @[44rem]:grid-cols-4' => $field->isOfVariant(), 'space-y-6' => ! $field->isOfVariant()])>
        @foreach ($inputs as $name => $input)
            <div class="min-w-0" wire:key="{{ $model }}-{{ $name }}" data-test="characteristic-{{ $name }}">
                @include($input->viewName(), [
                    'field' => $input,
                    'model' => $model.'.'.$name,
                    'fieldLabel' => $input->labelKey,
                    'readOnly' => $readOnly,
                    'images' => [],
                    'locale' => null,
                    'optionLabel' => fn (string $text): string => $text,
                    'suffixActions' => [],
                ])
            </div>
        @endforeach
    </div>
@elseif (! $field->isOfVariant())
    <flux:text>{{ __('hata-shop::panel.characteristics.none') }}</flux:text>
@endif
