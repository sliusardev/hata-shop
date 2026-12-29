<?php

namespace HataShop\Payment;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use HataShop\Support\MethodSettings;

/**
 * A way the buyer pays (`Shop::paymentMethods()`): the method is chosen with the order, and its instructions are told on
 * the thank-you page and in the buyer's letter. Money is taken on the site by `OnlineMethod` alone.
 */
abstract class PaymentMethod implements Entry
{
    use MethodSettings;

    public string|Closure|null $permission {
        get => null;
    }

    public function __construct(public readonly string $key, public readonly int $order = 0) {}

    protected function kind(): string
    {
        return 'payment';
    }

    abstract public function label(?string $locale = null): string;

    /**
     * Whether a buyer may choose it now, ticked aside.
     */
    public function isOffered(): bool
    {
        return true;
    }

    /**
     * What the shop says where the site's owner has written nothing.
     */
    public function defaultInstructions(?string $locale = null): string
    {
        return '';
    }

    /**
     * The owner's words in this language, else the shop's own.
     */
    public function instructions(?string $locale = null): string
    {
        return $this->writtenInstructions($locale) ?: $this->defaultInstructions($locale);
    }

    /**
     * The owner's own words alone: what stands beside a link to pay, where the method's usual words (that one will be
     * sent) would be untrue.
     */
    public function writtenInstructions(?string $locale = null): string
    {
        $written = config("hata-shop.payment_instructions.{$this->key}");
        $text = is_array($written) ? ($written[$locale ?? app()->getLocale()] ?? null) : null;

        return is_string($text) ? trim($text) : '';
    }
}
