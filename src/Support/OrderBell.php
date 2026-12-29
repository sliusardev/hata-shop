<?php

namespace HataShop\Support;

use Hata\Actions\Action;
use Hata\Notifications\Notification;
use Hata\Resources\Resources;
use Hata\Support\Permissions\UsersWithPermission;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Puts an order under the bell of everyone who may view orders. The number and the sum only: a notification outlives the
 * order.
 */
final class OrderBell
{
    public static function ring(int $id, int $number, Money $total, string $title): void
    {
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
    }
}
