<?php

namespace HataShop\Forms;

use Hata\Forms\Components\Field;
use Hata\Support\Localization\ContentLocales;

/**
 * A short text in every content language, `locale => text`, for a record that is one for all of them. The default language
 * is required when the field is; the others fall back to it.
 */
class LanguagesInput extends Field
{
    public function rulesAt(string $attribute): array
    {
        $locales = app(ContentLocales::class);
        $rules = [$attribute => [$this->isRequired ? 'required' : 'nullable', 'array']];

        foreach ($locales->codes() as $code) {
            $rules["{$attribute}.{$code}"] = [$this->isRequired && $code === $locales->defaultCode() ? 'required' : 'nullable', 'string', 'max:100'];
        }

        return $rules;
    }

    public function toStorage(mixed $formValue): mixed
    {
        $texts = [];

        foreach (is_array($formValue) ? $formValue : [] as $code => $text) {
            if (is_string($text) && trim($text) !== '') {
                $texts[$code] = trim($text);
            }
        }

        return $texts === [] ? null : $texts;
    }

    public function toForm(mixed $stored): mixed
    {
        $stored = is_array($stored) ? $stored : [];

        // a language the site has no more keeps its text
        return [...$stored, ...array_map(fn (string $code): string => (string) ($stored[$code] ?? ''), array_combine($codes = app(ContentLocales::class)->codes(), $codes))];
    }

    public function view(): string
    {
        return 'hata-shop::admin.fields.languages-input';
    }
}
