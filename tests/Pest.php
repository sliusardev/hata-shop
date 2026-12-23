<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use HataShop\Models\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/**
 * The site's content languages, the first one the default.
 */
function useLanguages(string ...$codes): void
{
    app(SiteSettings::class)->put([
        'content_locales' => array_map(fn (string $code): array => ['code' => $code, 'active' => true], array_values($codes)),
        'content_default_locale' => $codes[0],
    ]);
}

/**
 * A signed in user who may do everything with the shop's resources, or only what is named.
 *
 * @param  list<string>  $actions
 */
function shopUser(array $actions = ['view', 'create', 'edit', 'delete']): User
{
    $permissions = ['admin.access'];

    foreach (array_keys(app(Resources::class)->all()) as $key) {
        if (str_starts_with($key, 'shop-')) {
            array_push($permissions, ...array_map(fn (string $action): string => "{$key}.{$action}", $actions));
        }
    }

    $user = User::factory()->withPermissions($permissions)->create();
    test()->actingAs($user);

    return $user;
}

function shopResource(string $key): Resource
{
    return app(Resources::class)->get($key);
}

/**
 * Saves a record as its form does.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $children
 */
function saveShopRecord(string $key, array $data, ?Model $record = null, ?NewTranslation $translation = null, array $children = []): Model
{
    $user = auth()->user();

    return app(SaveRecord::class)->handle($user instanceof User ? $user : shopUser(), shopResource($key), $record, $data, children: $children, translation: $translation);
}

/**
 * A published category.
 *
 * @param  array<string, mixed>  $attributes
 */
function category(string $title, ?Category $parent = null, array $attributes = []): Category
{
    return Category::query()->create([
        'title' => $title,
        'parent_id' => $parent?->id,
        'locale' => $parent->locale ?? 'en',
        'status' => 'published',
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}
