<?php

namespace HataShop\Payment;

use Hata\Models\PaymentGateway;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * What the shop needs of the payment gateways, kept in the cache: "Buy now" draws the methods on every product page.
 * Forgotten when a gateway is saved or deleted.
 */
final class Gateways
{
    private const string KEY = 'hata-shop:gateways';

    /**
     * @return list<array{id: int, name: string, type: string, active: bool, test: bool}>
     */
    public static function all(): array
    {
        try {
            return Cache::memo()->rememberForever(self::KEY, fn (): array => array_values(PaymentGateway::query()->orderBy('id')->get()->map(fn (PaymentGateway $gateway): array => [
                'id' => $gateway->id,
                'name' => $gateway->name,
                'type' => $gateway->type,
                'active' => $gateway->is_active,
                'test' => $gateway->test_mode,
            ])->all()));
        } catch (QueryException) {
            // the site has not migrated yet: nothing is kept
            return [];
        }
    }

    public static function forget(): void
    {
        Cache::memo()->forget(self::KEY);
    }
}
