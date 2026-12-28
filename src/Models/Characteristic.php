<?php

namespace HataShop\Models;

use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\Slugs;
use HataShop\Characteristics\CharacteristicIndex;
use HataShop\Characteristics\Characteristics;
use HataShop\Enums\CharacteristicKind;
use HataShop\Filters\GoodsFilter;
use Illuminate\Database\Eloquent\Model;

/**
 * What goods are told apart by, made by a manager: a colour, a size, a weight. One record for every language, its names
 * inside. What a product has is kept on the product and its variants (`Models\Concerns\HasCharacteristics`).
 *
 * @property int $id
 * @property string $code its name in the address
 * @property array<string, string|null> $name by content language
 * @property CharacteristicKind $kind
 * @property array<string, string|null>|null $unit by content language
 * @property list<array{key: string, name: array<string, string|null>, color: string|null}>|null $options
 * @property bool $is_multiple
 * @property bool $of_variant
 * @property list<string>|null $categories the groups of translations of categories; null is every one
 * @property bool $is_shown
 * @property bool $is_filter
 * @property int $position
 */
class Characteristic extends Model
{
    protected $table = 'shop_characteristics';

    private ?bool $isUsed = null;

    protected $guarded = ['id'];

    protected $attributes = ['is_multiple' => false, 'of_variant' => false, 'is_shown' => true, 'is_filter' => true];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'kind' => CharacteristicKind::class,
            'unit' => 'array',
            'options' => 'array',
            'is_multiple' => 'boolean',
            'of_variant' => 'boolean',
            'categories' => 'array',
            'is_shown' => 'boolean',
            'is_filter' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $characteristic): void {
            $characteristic->position ??= (int) static::query()->max('position') + 1;
        });
        static::saving(function (self $characteristic): void {
            $characteristic->complete();
        });
        static::updated(function (self $characteristic): void {
            if ($characteristic->wasChanged('options')) {
                app(CharacteristicIndex::class)->forgetMissing($characteristic);
            }
        });
        static::deleting(function (self $characteristic): void {
            app(CharacteristicIndex::class)->forget($characteristic);
        });
        static::saved(fn () => app(Characteristics::class)->flush());
        static::deleted(fn () => app(Characteristics::class)->flush());
    }

    /**
     * Its name in the language (the page's when null), else in the default one.
     */
    public function label(?string $locale = null): string
    {
        return self::inLanguage($this->name, $locale);
    }

    public function unitLabel(?string $locale = null): string
    {
        return self::inLanguage($this->unit, $locale);
    }

    /**
     * The values there are to choose from, in the manager's order.
     *
     * @return array<string, string> a name by its key
     */
    public function choices(?string $locale = null): array
    {
        $choices = [];

        foreach ($this->options ?? [] as $option) {
            $choices[$option['key']] = self::inLanguage($option['name'], $locale);
        }

        return $choices;
    }

    /**
     * @return array<string, string> `#rrggbb` by a value's key, those that have one
     */
    public function colors(): array
    {
        return array_filter(array_column($this->options ?? [], 'color', 'key'), is_string(...));
    }

    /**
     * How many goods have it, or any of these values of it, in the trash too.
     *
     * @param  list<string>|null  $values
     */
    public function goodsCount(?array $values = null): int
    {
        return $this->exists ? app(CharacteristicIndex::class)->goodsCount($this, $values) : 0;
    }

    /**
     * Whether goods have it, asked once of this instance.
     */
    public function isUsed(): bool
    {
        return $this->isUsed ??= $this->goodsCount() > 0;
    }

    /**
     * @param  array<string, string|null>|null  $texts
     */
    private static function inLanguage(?array $texts, ?string $locale): string
    {
        $locales = app(ContentLocales::class);

        foreach ([$locale ?? app()->getLocale(), $locales->defaultCode(), ...array_keys($texts ?? [])] as $code) {
            if (filled($texts[$code] ?? null)) {
                return (string) $texts[$code];
            }
        }

        return '';
    }

    /**
     * What a form or code leaves out: the code and the values' keys, made from the names, and what the kind has no use of.
     */
    private function complete(): void
    {
        $default = app(ContentLocales::class)->defaultCode();

        if (blank($this->code)) {
            $this->code = $this->freeCode(Slugs::from(self::inLanguage($this->name, $default), $default));
        }

        // one variant is one size: several values belong to a product
        $this->is_multiple = $this->is_multiple && $this->kind === CharacteristicKind::Choice && ! $this->of_variant;
        $this->unit = $this->kind === CharacteristicKind::Number ? $this->unit : null;
        $categories = array_values((array) $this->getAttribute('categories'));
        $this->setAttribute('categories', $categories === [] ? null : $categories);

        if ($this->kind !== CharacteristicKind::Choice) {
            $this->options = null;

            return;
        }

        $given = array_filter((array) $this->getAttribute('options'), is_array(...));
        $taken = array_column($given, 'key');
        $options = [];

        foreach ($given as $option) {
            $name = array_filter((array) ($option['name'] ?? null), filled(...));
            $key = $option['key'] ?? null;

            // it is a part of addresses, so what a crafted form sends is made anew
            if (! is_string($key) || preg_match('/^[a-z0-9-]{1,60}$/D', $key) !== 1 || isset($options[$key])) {
                $slug = substr(Slugs::from(self::inLanguage($name, $default), $default), 0, 50);
                $key = self::free($slug === '' ? 'value' : $slug, fn (string $key): bool => isset($options[$key]) || in_array($key, $taken, true));
            }

            $options[$key] = ['key' => (string) $key, 'name' => $name, 'color' => filled($option['color'] ?? null) ? $option['color'] : null];
        }

        $this->options = array_values($options);
    }

    private function freeCode(string $slug): string
    {
        $slug = substr($slug, 0, 40);
        $taken = GoodsFilter::takenNames();

        return self::free(
            preg_match('/^[a-z]/', $slug) === 1 ? $slug : 'c-'.($slug === '' ? 'value' : $slug),
            fn (string $code): bool => in_array($code, $taken, true) || static::query()->where('code', $code)->whereKeyNot($this->getKey())->exists(),
        );
    }

    /**
     * @param  callable(string): bool  $taken
     */
    private static function free(string $text, callable $taken): string
    {
        $free = $text;

        for ($number = 2; $taken($free); $number++) {
            $free = "{$text}-{$number}";
        }

        return $free;
    }
}
