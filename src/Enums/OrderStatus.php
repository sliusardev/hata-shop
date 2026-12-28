<?php

namespace HataShop\Enums;

enum OrderStatus: string
{
    case New = 'new';
    case Confirmed = 'confirmed';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(?string $locale = null): string
    {
        return (string) __("hata-shop::orders.status.{$this->value}", locale: $locale);
    }

    /**
     * As the buyer reads it, on the pages of their account.
     */
    public function buyerLabel(): string
    {
        return (string) __("hata-shop::shop.status.{$this->value}");
    }

    /**
     * Whether the shop still has something to do for it.
     */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Completed, self::Cancelled], true);
    }

    /**
     * The badge's color in the admin.
     */
    public function color(): string
    {
        return match ($this) {
            self::New => 'sky',
            self::Confirmed => 'amber',
            self::Shipped => 'violet',
            self::Completed => 'green',
            self::Cancelled => 'zinc',
        };
    }

    /**
     * The step an order usually takes from here, or null when there is none.
     */
    public function next(): ?self
    {
        return match ($this) {
            self::New => self::Confirmed,
            self::Confirmed => self::Shipped,
            self::Shipped => self::Completed,
            self::Completed, self::Cancelled => null,
        };
    }
}
