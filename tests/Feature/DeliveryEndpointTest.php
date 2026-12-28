<?php

use Hata\Hata;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const CITY = '8d5a980d-391c-11dd-90d9-001a92567626';

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    config(['hata-shop.delivery_options.nova-poshta.key' => 'secret-key']);
    Http::preventStrayRequests();
});

function suggestions(string $field, string $query, array $refs = [], string $locale = 'uk', string $method = 'nova-poshta')
{
    return test()->getJson("/_shop/{$locale}/delivery/{$method}/{$field}?".http_build_query(['q' => $query, 'refs' => $refs]));
}

it('offers the cities that have a branch, asking once a day', function () {
    Http::fake(['api.novaposhta.ua/*' => Http::response(['success' => true, 'data' => [['Addresses' => [
        ['Present' => 'м. Київ', 'DeliveryCity' => CITY, 'Warehouses' => 900],
        ['Present' => 'с. Київка', 'DeliveryCity' => 'x', 'Warehouses' => 0],
    ]]]])]);

    $response = suggestions('city', ' Ки ')->assertOk()->assertExactJson(['options' => [['label' => 'м. Київ', 'ref' => CITY]]])->assertHeaderMissing('Set-Cookie');
    suggestions('city', 'ки')->assertOk()->assertJsonCount(1, 'options');

    expect($response->getContent())->not->toContain('secret-key');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['apiKey'] === 'secret-key' && $request['methodProperties']['CityName'] === 'ки');

    $this->travel(25)->hours();
    suggestions('city', 'ки');
    Http::assertSentCount(2);
});

it('lists the branch of the number typed first, in the visitor\'s language', function () {
    Http::fake(['api.novaposhta.ua/*' => Http::response(['success' => true, 'data' => [
        ['Number' => '120', 'Description' => 'Відділення №120', 'DescriptionRu' => 'Отделение №120'],
        ['Number' => '3', 'Description' => 'Відділення №3: вул. Садова, 12', 'DescriptionRu' => ''],
        ['Number' => '12', 'Description' => 'Відділення №12', 'DescriptionRu' => 'Отделение №12'],
    ]])]);

    expect(suggestions('branch', '12', ['city' => CITY])->json('options.*.label'))->toBe(['Відділення №12', 'Відділення №120', 'Відділення №3: вул. Садова, 12'])
        ->and(suggestions('branch', '12', ['city' => CITY], 'ru')->json('options.*.label'))->toBe(['Отделение №12', 'Отделение №120', 'Відділення №3: вул. Садова, 12']);
});

it('asks nothing for a query that cannot be answered', function (string $field, string $query, array $refs) {
    Http::fake();
    suggestions($field, $query, $refs)->assertOk()->assertExactJson(['options' => []]);
    Http::assertNothingSent();
})->with([
    'one letter' => ['city', 'к', []],
    'a long text' => ['city', str_repeat('к', 61), []],
    'no city chosen' => ['branch', '12', []],
    'a city that is no reference' => ['branch', '12', ['city' => 'x']],
    'a city that is a list' => ['branch', '12', ['city' => ['x']]],
]);

it('lets the buyer type while the carrier does not answer, and leaves it alone for a while', function (Closure $answer) {
    Http::fake(['api.novaposhta.ua/*' => $answer]);

    suggestions('city', 'київ')->assertOk()->assertExactJson(['options' => []]);
    suggestions('city', 'львів')->assertOk()->assertExactJson(['options' => []]);
    Http::assertSentCount(1);

    $this->travel(31)->seconds();
    suggestions('city', 'київ');
    Http::assertSentCount(2);
})->with([
    'an error' => [fn () => fn () => Http::response('', 500)],
    'no JSON' => [fn () => fn () => Http::response('<html>')],
]);

it('finds nothing for what the carrier cannot read, and goes on asking it', function (string $code) {
    Http::fake(['api.novaposhta.ua/*' => Http::sequence()
        ->push(['success' => false, 'data' => [], 'errors' => ['Refused'], 'errorCodes' => [$code]])
        ->push(['success' => true, 'data' => [['Addresses' => [['Present' => 'м. Київ', 'DeliveryCity' => CITY, 'Warehouses' => 900]]]]])]);

    suggestions('city', 'kyiv')->assertOk()->assertExactJson(['options' => []]);
    suggestions('city', 'kyiv')->assertOk()->assertExactJson(['options' => []]);
    suggestions('city', 'київ')->assertOk()->assertJsonCount(1, 'options');
    Http::assertSentCount(2);
})->with(['letters it does not take' => '20000500652', 'a city it does not know' => '20000900768']);

it('limits the questions of one visitor', function () {
    Http::fake();

    foreach (range(1, 60) as $question) {
        suggestions('city', 'к')->assertOk();
    }

    suggestions('city', 'к')->assertTooManyRequests()->assertExactJson(['options' => []]);
});

it('answers only for what is offered', function () {
    suggestions('street', 'x')->assertNotFound();
    suggestions('city', 'ки', [], 'uk', 'ukrposhta')->assertNotFound();

    config(['hata-shop.delivery' => ['ukrposhta']]);
    suggestions('city', 'ки')->assertNotFound();

    config(['hata-shop.delivery' => ['nova-poshta']]);
    Hata::features()->switch(['cart' => false, 'quick-order' => false]);
    suggestions('city', 'к')->assertNotFound();
});

it('leaves the carrier alone when it refuses more than one visitor can ask', function () {
    Http::fake(['api.novaposhta.ua/*' => Http::response(['success' => false, 'errors' => ['Too many requests']])]);

    foreach (range(1, 110) as $number) {
        test()->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$number]);
        suggestions('city', 'місто '.$number)->assertOk();
    }

    Http::assertSentCount(101);
});

it('does not stop asking for everyone because one question was refused', function () {
    Http::fake(['api.novaposhta.ua/*' => Http::sequence()
        ->push(['success' => false, 'data' => [], 'errors' => ['CityRef is incorrect'], 'errorCodes' => ['1']])
        ->push(['success' => true, 'data' => [['Addresses' => [['Present' => 'м. Київ', 'DeliveryCity' => CITY, 'Warehouses' => 900]]]]])]);

    suggestions('branch', '1', ['city' => '00000000-0000-4000-8000-000000000000'])->assertOk()->assertExactJson(['options' => []]);
    // the same question is not asked again at once
    suggestions('branch', '1', ['city' => '00000000-0000-4000-8000-000000000000'])->assertOk()->assertExactJson(['options' => []]);
    suggestions('city', 'київ')->assertOk()->assertJsonCount(1, 'options');
    Http::assertSentCount(2);
});
