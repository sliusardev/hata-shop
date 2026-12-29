<?php

namespace Tests\Fixtures;

use Hata\Models\PaymentAttempt;
use Hata\Payments\AttemptRequest;
use Hata\Payments\NextStep;
use Hata\Payments\Notice;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentProvider;
use Hata\Payments\Redirect;

/**
 * A service that answers with an address of its own, or does not answer at all.
 */
final class FakeProvider implements PaymentProvider
{
    public static bool $down = false;

    public static function type(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Fake Pay';
    }

    public function schema(): array
    {
        return [];
    }

    public function supports(string $currency): bool
    {
        return $currency === 'UAH';
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        return self::$down
            ? throw new PaymentFailed('The service is down.')
            : new Redirect('https://pay.example/'.$attempt->reference, 'fake-'.$attempt->reference, now()->addDay());
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        throw PaymentFailed::unanswered();
    }
}
