<?php

namespace HataShop\Messages;

use Hata\Outbox\OutgoingMessage;
use Hata\Resources\Resources;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Models\OrderItem;
use HataShop\Payment\OrderPayments;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Model;

/**
 * What the shop's messages about an order share: the placeholders, what a layout receives, the invented order.
 */
abstract class OrderMessage extends OutgoingMessage
{
    private const array PLACEHOLDERS = ['number', 'total', 'name', 'phone', 'delivery', 'payment', 'comment', 'goods', 'payment_url'];

    /**
     * `team` or `customer`: the lines `shop.messages.<this>`.
     */
    abstract protected function lines(): string;

    public function label(): string
    {
        return (string) __("hata-shop::orders.messages.{$this->lines()}");
    }

    public function group(): string
    {
        return (string) __('hata-shop::panel.menu');
    }

    public function placeholders(): array
    {
        return array_combine(self::PLACEHOLDERS, array_map(fn (string $name): string => (string) __("hata-shop::orders.placeholders.{$name}"), self::PLACEHOLDERS));
    }

    /**
     * @param  Order  $record
     */
    public function values(Model $record): array
    {
        return [
            'number' => (string) $record->number,
            'total' => $record->total()->format(),
            'name' => $record->name,
            'phone' => $record->phone,
            'delivery' => (string) $this->delivery($record),
            'payment' => (string) $this->payment($record),
            'comment' => (string) $record->comment,
            'goods' => $this->goods($record),
            'payment_url' => (string) $this->payUrl($record),
        ];
    }

    public function defaults(string $locale): array
    {
        // a field a message starts without has no line
        $line = function (string $field) use ($locale): string {
            $key = "hata-shop::shop.messages.{$this->lines()}.{$field}";
            $text = (string) __($key, locale: $locale);

            return $text === $key ? '' : $text;
        };

        return ['subject' => $line('subject'), 'intro' => $line('intro'), 'outro' => $line('outro'), 'short' => $line('short')];
    }

    /**
     * @return array<string, string>
     */
    public function layoutLabels(): array
    {
        return ['table' => (string) __('hata-shop::orders.layouts.table'), 'full' => (string) __('hata-shop::orders.layouts.full')];
    }

    public function layouts(): array
    {
        return ['full' => "hata-shop::mail.shop-order-{$this->lines()}.full"];
    }

    /**
     * @param  Order  $record
     */
    public function viewData(Model $record): array
    {
        return ['order' => $record, 'items' => $record->items, 'delivery' => $this->delivery($record), 'phones' => Shop::phones(),
            'payment' => $this->payment($record), 'instructions' => $this->instructions($record), 'payUrl' => $this->payUrl($record)];
    }

    public function sample(): Order
    {
        $order = (new Order)->forceFill([
            'id' => 0, 'number' => 1024, 'source' => 'cart', 'locale' => app()->getLocale(),
            'name' => 'Olena Koval', 'phone' => '+380500000000', 'email' => 'olena@example.com',
            'delivery_method' => 'nova-poshta', 'delivery' => ['city' => 'Київ', 'branch' => '1'],
            'payment_method' => 'on-delivery', 'comment' => null, 'currency' => Shop::currency(), 'total' => '480.00', 'created_at' => now(),
        ]);
        $item = (new OrderItem)->forceFill(['title' => 'Crackers', 'variant_name' => '12 × 100 g', 'sku' => 'CR-12', 'url' => null, 'unit_price' => '240.00', 'quantity' => 2, 'total' => '480.00']);

        return $order->setRelation('items', $order->newCollection([$item]))
            ->setRelation('events', $order->newCollection([(new OrderEvent)->forceFill(['type' => OrderEvent::PLACED])]));
    }

    /**
     * "Nova Poshta: Kyiv, 4", or null for an order without delivery.
     */
    protected function delivery(Order $order): ?string
    {
        if ($order->delivery_method === null) {
            return null;
        }

        $locale = app()->getLocale();

        // a method's summary starts with its name; a method the site no longer offers has only its key
        return Shop::deliveryMethods()->find($order->delivery_method)?->summary($order->delivery ?? [], $locale)
            ?? implode(': ', array_filter([$order->delivery_method, implode(', ', $order->delivery ?? [])], filled(...)));
    }

    /**
     * Two lines for each: "• Crackers (Box of 12 packs)", "2 × 240 ₴ = 480 ₴".
     */
    private function goods(Order $order): string
    {
        return $order->items
            ->map(fn (OrderItem $item): string => "• {$item->title}".($item->variant_name === null ? '' : " ({$item->variant_name})")
                ."\n   {$item->quantity} × {$item->unitPrice()->format()} = {$item->total()->format()}")
            ->implode("\n");
    }

    /**
     * Where the buyer pays what is left; null when there is nothing to pay or no payment for it.
     */
    protected function payUrl(Order $order): ?string
    {
        // the invented order of the preview has nothing stored to pay
        return $order->exists ? (app(OrderPayments::class)->forBuyer($order)['url'] ?? null) : url('/pay/example');
    }

    protected function payment(Order $order): ?string
    {
        return $order->payment_method === null ? null : Shop::paymentMethods()->labelOf($order->payment_method, app()->getLocale());
    }

    protected function instructions(Order $order): string
    {
        return Shop::paymentMethods()->find((string) $order->payment_method)?->instructions(app()->getLocale()) ?? '';
    }

    protected function adminUrl(Order $order): ?string
    {
        return app(Resources::class)->find('shop-orders')?->getUrl('edit', ['record' => $order->id]);
    }
}
