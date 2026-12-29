<?php

namespace HataShop\Payment;

use Hata\Forms\Components\Select;
use Hata\Hata;
use Hata\Payments\HoldsPayments;
use HataShop\Shop;

/**
 * Paying online through one of the site's payment gateways. Each gateway is a method of its own, worked out as the
 * registry is read (`PaymentMethods::extraEntries()`), so the shop names no service.
 */
final class OnlineMethod extends PaymentMethod
{
    private const string PREFIX = 'online-';

    /**
     * @param  array{id: int, name: string, type: string, active: bool, test: bool}  $gateway
     */
    public function __construct(private readonly array $gateway)
    {
        // after the methods paid outside the site
        parent::__construct(self::PREFIX.$gateway['id'], 100 + $gateway['id']);
    }

    public static function is(?string $key): bool
    {
        return self::gatewayId($key) !== null;
    }

    public static function gatewayId(?string $key): ?int
    {
        return $key !== null && preg_match('/^online-(\d+)$/D', $key, $found) === 1 ? (int) $found[1] : null;
    }

    public function label(?string $locale = null): string
    {
        $named = config("hata-shop.payment_names.{$this->key}");
        $name = is_array($named) ? ($named[$locale ?? app()->getLocale()] ?? null) : null;

        return is_string($name) && trim($name) !== ''
            ? trim($name)
            : (string) __('hata-shop::shop.payment.online.label', ['service' => Hata::payments()->label($this->gateway['type'])], $locale);
    }

    public function defaultInstructions(?string $locale = null): string
    {
        return match ($this->when()) {
            PaymentMoment::AfterConfirmation => (string) __('hata-shop::shop.payment.online.later', [], $locale),
            PaymentMoment::HoldAtCheckout => (string) __('hata-shop::shop.payment.online.held', [], $locale),
            PaymentMoment::AtCheckout => '',
        };
    }

    public function settings(): array
    {
        $days = $this->holdDays();

        return [
            Select::make('when')
                ->label('hata-shop::panel.settings.pay_when')
                ->options([
                    PaymentMoment::AtCheckout->value => 'hata-shop::panel.settings.pay_at_checkout',
                    ...$days === null ? [] : [PaymentMoment::HoldAtCheckout->value => (string) __('hata-shop::panel.settings.pay_hold', ['days' => $days])],
                    PaymentMoment::AfterConfirmation->value => 'hata-shop::panel.settings.pay_after_confirmation',
                ])
                ->selectablePlaceholder(false),
        ];
    }

    public function when(): PaymentMoment
    {
        $when = PaymentMoment::tryFrom((string) $this->setting('when')) ?? PaymentMoment::AtCheckout;

        // saved for a service that held, which the gateway no longer is
        return $when === PaymentMoment::HoldAtCheckout && $this->holdDays() === null ? PaymentMoment::AtCheckout : $when;
    }

    /**
     * How long the service keeps a hold; null where it cannot hold.
     */
    private function holdDays(): ?int
    {
        $provider = Hata::payments()->provider($this->gateway['type']);

        return $provider instanceof HoldsPayments ? $provider->holdDays() : null;
    }

    /**
     * Whether the gateway can take a buyer's money now. In production nobody at checkout is offered a test one.
     */
    public function isOffered(): bool
    {
        return $this->gateway['active']
            && Hata::features()->active('payments')
            && ! ($this->gateway['test'] && app()->isProduction())
            && Hata::payments()->provider($this->gateway['type'])?->supports(Shop::currency()) === true;
    }
}
