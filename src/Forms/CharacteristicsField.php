<?php

namespace HataShop\Forms;

use Closure;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use HataShop\Characteristics\Characteristics;
use HataShop\Enums\CharacteristicKind;
use HataShop\Models\Characteristic;
use Illuminate\Support\Str;

/**
 * The values of the characteristics a product, or with `ofVariant()` a row of its variants, has: an input for each that the
 * chosen category has. What it does not have keeps its value and is not shown. The characteristics are read as the form is
 * drawn, never as it is declared.
 */
class CharacteristicsField extends Field
{
    private bool $ofVariant = false;

    public function ofVariant(bool $on = true): static
    {
        $this->ofVariant = $on;

        return $this;
    }

    public function isOfVariant(): bool
    {
        return $this->ofVariant;
    }

    /**
     * What to draw for goods of the category, by the name under which the state holds the value.
     *
     * @return array<string, Field>
     */
    public function inputs(mixed $category): array
    {
        $inputs = [];

        foreach (app(Characteristics::class)->ofCategory(is_numeric($category) ? (int) $category : null, $this->ofVariant) as $id => $characteristic) {
            $inputs[self::name($id)] = $this->input($characteristic);
        }

        return $inputs;
    }

    public function rulesAt(string $attribute): array
    {
        return [
            $attribute => ['nullable', 'array'],
            // a value that is gone meanwhile is left out as the product is saved; a number must be one
            "{$attribute}.*" => [function (string $attribute, mixed $value, Closure $fail): void {
                $characteristic = app(Characteristics::class)->find(self::idOf(Str::afterLast($attribute, '.')));

                if ($characteristic?->kind === CharacteristicKind::Number && filled($value) && (! is_scalar($value) || preg_match(Characteristics::NUMBER, trim((string) $value)) !== 1)) {
                    $fail('hata-shop::validation.characteristic_number')->translate(['name' => $characteristic->label()]);
                }
            }],
        ];
    }

    public function toStorage(mixed $formValue): mixed
    {
        $values = [];

        foreach (is_array($formValue) ? $formValue : [] as $name => $value) {
            $values[self::idOf((string) $name) ?? ''] = $value;
        }

        return app(Characteristics::class)->clean($values, $this->ofVariant) ?: null;
    }

    public function toForm(mixed $stored): mixed
    {
        $state = [];

        foreach (app(Characteristics::class)->all() as $id => $characteristic) {
            if ($characteristic->of_variant === $this->ofVariant) {
                $value = is_array($stored) ? $stored[$id] ?? null : null;
                $state[self::name($id)] = match ($characteristic->kind) {
                    CharacteristicKind::Flag => (bool) $value,
                    CharacteristicKind::Number => is_scalar($value) ? (string) $value : '',
                    CharacteristicKind::Choice => $characteristic->is_multiple ? array_values((array) $value) : (string) (((array) $value)[0] ?? ''),
                };
            }
        }

        return $state;
    }

    public function view(): string
    {
        return 'hata-shop::admin.fields.characteristics';
    }

    private function input(Characteristic $characteristic): Field
    {
        $name = self::name($characteristic->id);
        $label = $characteristic->label();
        $unit = $characteristic->unitLabel();

        return match ($characteristic->kind) {
            CharacteristicKind::Flag => Toggle::make($name)->label($label),
            CharacteristicKind::Number => TextInput::make($name)->label($unit === '' ? $label : "{$label}, {$unit}"),
            CharacteristicKind::Choice => $characteristic->is_multiple
                ? CheckboxList::make($name)->label($label)->options($characteristic->choices())->columns(3)
                : Select::make($name)->label($label)->options($characteristic->choices()),
        };
    }

    private static function name(int $id): string
    {
        return "c{$id}";
    }

    private static function idOf(string $name): ?int
    {
        return preg_match('/^c(\d+)$/D', $name, $found) === 1 ? (int) $found[1] : null;
    }
}
