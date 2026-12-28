<?php

namespace HataShop\Listeners;

use Hata\Actions\Action;
use Hata\Notifications\Notification;
use Hata\Resources\Resources;
use Hata\Support\Permissions\UsersWithPermission;
use HataShop\Events\OrderPlaced;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Puts a new order under the bell of everyone who may view orders.
 */
final class RingTheBell
{
    /**
     * Once the response is sent, so the buyer waits for none of it. The number and the sum only: a notification outlives
     * the order.
     */
    public function handle(OrderPlaced $event): void
    {
        [$id, $number, $total, $title] = [$event->order->id, $event->order->number, $event->order->total(), $event->order->looksLikeSpam() ? 'title_suspect' : 'title'];

        defer(function () use ($id, $number, $total, $title): void {
            try {
                $orders = app(Resources::class)->find('shop-orders');

                // no panel shows the orders, so there is nowhere to lead
                if ($orders === null) {
                    return;
                }

                $url = $orders->getUrl('edit', ['record' => $id]);

                foreach (UsersWithPermission::query('shop-orders.view')->get() as $user) {
                    $locale = $user->preferredLocale();

                    Notification::make()
                        ->title((string) __("hata-shop::orders.bell.{$title}", locale: $locale))
                        ->body((string) __('hata-shop::orders.bell.body', ['number' => $number, 'total' => $total->format($locale)], $locale))
                        ->icon('shopping-cart')
                        ->actions([Action::make('open')->label((string) __('hata-shop::orders.bell.open', locale: $locale))->url($url)->markAsRead()])
                        ->sendToDatabase($user);
                }
            } catch (Throwable $exception) {
                // never its text, which may quote the query
                Log::warning('An order could not be put under the bell.', ['order' => $id, 'exception' => $exception::class]);
            }
        }, always: true);
    }
}
