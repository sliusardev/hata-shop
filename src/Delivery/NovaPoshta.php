<?php

namespace HataShop\Delivery;

use Hata\Forms\Components\TextInput;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Nova Poshta: a city and a branch or a parcel locker, offered from the carrier's own list while the buyer types. The
 * site asks for them, so the API key stays on the server.
 */
final class NovaPoshta extends DeliveryMethod
{
    private const string API = 'https://api.novaposhta.ua/v2.0/json/';

    private const string DOWN = 'hata-shop:nova-poshta:down';

    private const string REFUSED = 'hata-shop:nova-poshta:refused';

    /**
     * Refusals in a minute after which the carrier is left alone; one visitor may ask 60 questions.
     */
    private const int REFUSALS = 100;

    /**
     * Refusals of what was typed, not of the site: "CityName has invalid characters" (Latin letters are) and "City not
     * found". Nothing is found then, and the carrier is not down.
     */
    private const array NOTHING_FOUND = ['20000500652', '20000900768'];

    public function __construct()
    {
        parent::__construct('nova-poshta', 10);
    }

    public function label(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.delivery.nova_poshta.label', [], $locale);
    }

    public function settings(): array
    {
        return [
            TextInput::make('key')
                ->label('hata-shop::panel.settings.nova_poshta_key')
                ->helperText('hata-shop::panel.settings.nova_poshta_key_help')
                ->password(),
        ];
    }

    public function fields(): array
    {
        return ['city', 'branch'];
    }

    public function fieldLabel(string $field, ?string $locale = null): string
    {
        return (string) __("hata-shop::shop.delivery.nova_poshta.{$field}", [], $locale);
    }

    public function suggests(string $field): bool
    {
        return in_array($field, $this->fields(), true);
    }

    /**
     * Each question is asked once a day. While the carrier does not answer nobody waits for it: it is left alone for
     * half a minute. A refusal costs only the question refused: the visitor names a part of it, and must not switch the
     * suggestions off for everyone.
     */
    public function suggest(string $field, string $query, array $refs, string $locale): array
    {
        $query = mb_strtolower(Str::squish($query));
        $city = $refs['city'] ?? '';

        if (mb_strlen($query) > 60 || ($field === 'city' ? mb_strlen($query) < 2 : ! Str::isUuid($city))) {
            return [];
        }

        $key = 'hata-shop:nova-poshta:'.hash('xxh128', implode('|', [$field, $field === 'city' ? '' : $city, $locale === 'ru' ? 'ru' : 'uk', $query]));

        try {
            $known = Cache::get($key);

            if (is_array($known)) {
                /** @var list<array{label: string, ref: string|null}> $known */
                return $known;
            }

            if (Cache::has(self::DOWN)) {
                return [];
            }

            $options = $field === 'city' ? $this->cities($query) : $this->branches($city, $query, $locale);
            Cache::put($key, $options, now()->addDay());

            return $options;
        } catch (UnexpectedValueException $refused) {
            rescue(function () use ($key, $refused): void {
                Cache::put($key, [], 30);

                $count = RateLimiter::hit(self::REFUSED, 60);

                if ($count === 1) {
                    Log::warning('Nova Poshta refused a question.', ['codes' => $refused->getMessage()]);
                }

                // more than one visitor can ask: it is the site that is refused
                if ($count > self::REFUSALS) {
                    Cache::put(self::DOWN, true, 30);
                }
            }, report: false);

            return [];
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the request with the key
            Log::warning('Nova Poshta did not answer.', ['exception' => $exception::class]);
            rescue(fn () => Cache::put(self::DOWN, true, 30), report: false);

            return [];
        }
    }

    /**
     * @return list<array{label: string, ref: string|null}>
     */
    private function cities(string $query): array
    {
        $found = $this->ask('searchSettlements', ['CityName' => $query, 'Limit' => '8', 'Page' => '1'])[0]['Addresses'] ?? [];
        $options = [];

        foreach (is_array($found) ? $found : [] as $city) {
            if ((int) ($city['Warehouses'] ?? 0) > 0) {
                $options[] = ['label' => (string) $city['Present'], 'ref' => (string) $city['DeliveryCity']];
            }
        }

        return $options;
    }

    /**
     * A number typed lists that branch first, then those it begins, then the addresses it is in.
     *
     * @return list<array{label: string, ref: string|null}>
     */
    private function branches(string $city, string $query, string $locale): array
    {
        $found = $this->ask('getWarehouses', ['CityRef' => $city, 'FindByString' => $query, 'Limit' => '50', 'Page' => '1']);

        if (ctype_digit($query)) {
            $rank = fn (array $branch): int => match (true) {
                (string) ($branch['Number'] ?? '') === $query => 0,
                str_starts_with((string) ($branch['Number'] ?? ''), $query) => 1,
                default => 2,
            };
            usort($found, fn (array $a, array $b): int => $rank($a) <=> $rank($b));
        }

        return array_map(fn (array $branch): array => [
            'label' => (string) (($locale === 'ru' ? $branch['DescriptionRu'] ?? null : null) ?: $branch['Description']),
            'ref' => null,
        ], $found);
    }

    /**
     * @param  array<string, string>  $properties
     * @return list<array<string, mixed>>
     */
    private function ask(string $method, array $properties): array
    {
        $answer = Http::timeout(4)->connectTimeout(2)->acceptJson()->post(self::API, [
            'apiKey' => (string) $this->setting('key'),
            'modelName' => 'AddressGeneral',
            'calledMethod' => $method,
            'methodProperties' => $properties,
        ])->throw()->json();

        if (is_array($answer) && is_array($answer['errorCodes'] ?? null) && array_intersect(array_filter($answer['errorCodes'], is_scalar(...)), self::NOTHING_FOUND) !== []) {
            return [];
        }

        if (is_array($answer) && ($answer['success'] ?? null) === false) {
            // the codes alone: the carrier's text may repeat what was typed
            throw new UnexpectedValueException(implode(', ', array_filter((array) ($answer['errorCodes'] ?? []), fn (mixed $code): bool => is_scalar($code) && ctype_digit((string) $code))));
        }

        if (! is_array($answer) || ($answer['success'] ?? false) !== true || ! is_array($answer['data'] ?? null)) {
            throw new RuntimeException('Nova Poshta answered with something else.');
        }

        return array_values(array_filter($answer['data'], is_array(...)));
    }
}
