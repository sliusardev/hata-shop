<?php

namespace HataShop\Forms;

use Hata\Actions\Action;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\Select;
use HataShop\Characteristics\Characteristics;
use HataShop\Enums\CharacteristicKind;
use HataShop\Models\Characteristic;
use Illuminate\Support\Facades\DB;

/**
 * "Add a value" over the characteristics of a product's form: a new colour or size of the shop, without leaving the product.
 * It is stored at once and is then there to be chosen. For who may edit characteristics.
 */
class AddCharacteristicValue extends Action
{
    private bool $ofVariant = false;

    public static function getDefaultName(): ?string
    {
        return 'addCharacteristicValue';
    }

    public function ofVariant(bool $on = true): static
    {
        $this->ofVariant = $on;

        return $this;
    }

    protected function setUp(): void
    {
        $this->label('hata-shop::panel.characteristics.add_value')->icon('plus')
            ->modalHeading('hata-shop::panel.characteristics.add_value')
            ->authorize(fn (): bool => auth()->user()?->can('shop-characteristics.edit') === true)
            ->visible(fn (): bool => $this->choices() !== [])
            ->schema(fn (): array => [
                Select::make('characteristic')->label('hata-shop::resources.shop-characteristics.label')->options($this->choices())->required(),
                LanguagesInput::make('name')->label('hata-shop::panel.characteristics.value')->required(),
                ColorPicker::make('color')->label('hata-shop::panel.characteristics.color'),
            ])
            ->action(function (array $data): void {
                DB::transaction(function () use ($data): void {
                    // two managers may add at once
                    $characteristic = Characteristic::query()->lockForUpdate()->findOrFail((int) $data['characteristic']);
                    $characteristic->options = [...$characteristic->options ?? [], ['key' => '', 'name' => $data['name'], 'color' => $data['color'] ?? null]];
                    $characteristic->save();
                });
            })
            ->successNotificationTitle('hata-shop::panel.characteristics.value_added');
    }

    /**
     * @return array<int, string>
     */
    private function choices(): array
    {
        $category = data_get($this->getLivewire(), 'data.category_id');
        $characteristics = app(Characteristics::class)->ofCategory(is_numeric($category) ? (int) $category : null, $this->ofVariant);

        return array_map(
            fn (Characteristic $characteristic): string => $characteristic->label(),
            array_filter($characteristics, fn (Characteristic $characteristic): bool => $characteristic->kind === CharacteristicKind::Choice),
        );
    }
}
