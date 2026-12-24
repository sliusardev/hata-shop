<?php

namespace HataShop\Support;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Support\Settings\SiteSettings;

/**
 * A delivery or payment method's own settings: what it declares appears on the shop's settings page while the method is
 * switched on, and is written over `hata-shop.<kind>_options.<key>`.
 */
trait MethodSettings
{
    /**
     * `delivery` or `payment`.
     */
    abstract protected function kind(): string;

    /**
     * The method's fields by short names: `TextInput::make('key')->password()` is a secret, stored encrypted. None is
     * `required()`: the form holds them while the method is off too.
     *
     * @return list<Field>
     */
    public function settings(): array
    {
        return [];
    }

    /**
     * What the site's owner or its config says in one of them.
     */
    public function setting(string $name): mixed
    {
        return config($this->settingPath($name));
    }

    /**
     * The fields as the settings tab holds them, under their site settings' keys.
     *
     * @return list<Field>
     */
    public function settingFields(): array
    {
        return array_map(fn (Field $field): Field => $field->renamed($this->settingKey($field->name)), $this->settings());
    }

    public function defineSettings(SiteSettings $settings): void
    {
        foreach ($this->settings() as $field) {
            $settings->define(
                $this->settingKey($field->name),
                $this->settingPath($field->name),
                $field instanceof Toggle ? 'bool' : null,
                encrypted: $field instanceof TextInput && $field->isPassword,
            );
        }
    }

    private function settingKey(string $name): string
    {
        return "shop_{$this->kind()}_{$this->key}_{$name}";
    }

    private function settingPath(string $name): string
    {
        return "hata-shop.{$this->kind()}_options.{$this->key}.{$name}";
    }
}
