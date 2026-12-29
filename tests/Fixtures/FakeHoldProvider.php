<?php

namespace Tests\Fixtures;

use Hata\Models\PaymentAttempt;
use Hata\Payments\AttemptRequest;
use Hata\Payments\AttemptState;
use Hata\Payments\HoldsPayments;
use Hata\Payments\NextStep;
use Hata\Payments\Notice;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentProvider;
use Hata\Payments\Redirect;

/**
 * A service that holds money and whose capture and release may be refused or go unanswered.
 */
final class FakeHoldProvider implements HoldsPayments, PaymentProvider
{
    /**
     * `ok`, `refuse`, `keys` or `silent`
     */
    public static string $answer = 'ok';

    /**
     * @var list<array{string, int}> what was asked, with the sum
     */
    public static array $calls = [];

    /**
     * @var array<string, array{AttemptState, int}> what was done, by reference
     */
    private static array $done = [];

    public static function reset(): void
    {
        self::$answer = 'ok';
        self::$calls = [];
        self::$done = [];
    }

    public static function type(): string
    {
        return 'fake-hold';
    }

    public function label(): string
    {
        return 'Fake Hold';
    }

    public function schema(): array
    {
        return [];
    }

    public function supports(string $currency): bool
    {
        return true;
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        return new Redirect('https://hold.example/'.$attempt->reference, 'hold-'.$attempt->reference, now()->addDay());
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        [$state, $amount] = self::$done[$attempt->reference] ?? throw PaymentFailed::unanswered();

        return new Notice($attempt->reference, 'hold-'.$attempt->reference, $state, $attempt->amount, 'UAH', captured: $state === AttemptState::Paid ? $amount : null);
    }

    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->answer('capture', $attempt, AttemptState::Paid, $amount);
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->answer('release', $attempt, AttemptState::Released, $attempt->amount);
    }

    public function holdDays(): int
    {
        return 9;
    }

    public function capturesPart(): bool
    {
        return true;
    }

    private function answer(string $asked, PaymentAttempt $attempt, AttemptState $state, int $amount): void
    {
        self::$calls[] = [$asked, $amount];

        match (self::$answer) {
            'refuse' => throw new PaymentFailed('The service refused.'),
            'keys' => throw new PaymentFailed('hata::payments.errors.keys'),
            'silent' => throw PaymentFailed::unanswered(),
            default => self::$done[$attempt->reference] = [$state, $amount],
        };
    }
}
