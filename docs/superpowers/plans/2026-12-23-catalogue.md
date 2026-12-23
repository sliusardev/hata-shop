# Catalogue Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** the package exists, connects to a Hata panel in one line, and shows a catalogue: categories, products and variants in the admin and on the public site.

**Architecture:** what the catalogue lacks in Hata is built in Hata first and released (v0.42.0). The package is a service provider (tables, translations, config, views), a `ShopPlugin` (what a panel shows) and two resources on Hata's engine; public pages are the resources' own, with the package's views behind the theme's.

**Tech Stack:** PHP `^8.4`, `sliusardev/hata: ^0.42`, Testbench 11, Pest 5, Larastan level 7, Pint (preset `laravel`). No JavaScript in this plan.

**Spec:** `docs/superpowers/specs/2026-12-22-hata-shop-design.md`, step 2 of "Order of work". Cart, orders, letters and settings (steps 3 and 4) get plans of their own.

## Global Constraints

- The repository is public: no client's name, text, price, address or photo in code, tests, docs or commit messages. Examples are invented.
- Money is `decimal(12,2)` in the database, integer minor units in PHP, one currency from the config (`UAH`).
- Catalogue pages start no session, run no cart query and no Livewire.
- Namespace `HataShop\`, config and view/translation namespace `hata-shop`, tables `shop_*`, resource keys `shop-categories` and `shop-products`, plugin id `shop`, menu group `shop`.
- Lines in `en` and `uk`; public lines also `ru`. A parity test holds them equal.
- Hata is changed only by general features, with spec, guide and tests there; nothing about a shop enters it.
- Merge, push and tag in either repository only on the owner's yes.

## Review Focus

- A price typed with a comma (`120,50`): refused with an error on that row, never stored as 12050. (Task 3)
- Two active variants with neither `units` nor `label`: the buyer cannot tell them apart, so the form refuses them. (Task 3)
- A category put under itself or under its own subcategory: refused, and a loop already in the table hangs no page. (Task 2)
- `?variant=` naming another product's, an inactive or a garbage id: the page opens with the default variant. (Task 4)
- A published product in a draft subcategory: not listed on the parent category's page. (Task 4)

## Files of the package

| Path | Responsibility |
|---|---|
| `src/HataShopServiceProvider.php` | config, migrations, translations, views, publishes `hata-shop-config`, `hata-shop-assets` |
| `src/ShopPlugin.php` | what a panel shows: the two resources, the menu group |
| `src/Shop.php` | the package's front door: `resource(string $name)`, `currency()` |
| `src/Support/Money.php` | minor units, decimal, printing |
| `src/Models/{Category,Product,Variant}.php` | the tables |
| `src/Models/Concerns/HasPosition.php` | a new record goes last; a translation takes its group's place |
| `src/Resources/{CategoryResource,ProductResource}.php` | admin and public pages |
| `src/Support/CategoryTree.php` | the subtree and the parents of a category |
| `resources/views/site/{category,product,catalog}.blade.php`, `site/partials/product-card.blade.php` | built-in public views |
| `resources/css/shop.css` | their styles, plain CSS, published, no build |
| `workbench/`, `tests/` | the test host (its own `User` on `IsHataUser`) and the suite |

---

### Task 1: Hata v0.42.0, what the catalogue lacks

In `~/Herd/hata`, branch `shop-needs` from `main`. Five general additions; nothing here names a shop.

**Files:**
- Modify: `src/Forms/Components/Relationships/HasManyRepeater.php`, `src/Resources/Resource.php`, `src/Support/Resources/ResourcePage.php`, the class `ThemeViews`, `src/Livewire/Admin/ResourceListPage.php` and its list view, `resources/views/layouts/site.blade.php`
- Create: `src/Actions/Resources/ReorderRecords.php`
- Test: `tests/Feature/Resources/{HasManyRowsTest,PublicPageTest}.php`, new `tests/Feature/Resources/ReorderRecordsTest.php`, new `tests/Browser/ReorderRecordsTest.php`
- Docs: specs `resources`, `forms`, `themes`, `package`; the guide `website/src/content/docs/data/resources-and-pages.md`; decision 138; `CLAUDE.md` index; roadmap item 9

**Interfaces (produces):**
- `HasManyRepeater::minItems(int $min): static`, also carried over from `Repeater::minItems()` called before `relationship()` (today it is lost without a word). Error under the rows, at `children.<name>`.
- `Resource::publicView(Model $record): ?string` and `Resource::publicListView(): ?string`, null by default: a full view name used after the theme's views and before `hata::site.resource` / `hata::site.resource-list`. A package brings its own look this way.
- `Resource::getPublicAncestors(Model $record, Collection $ancestors): Collection`, returning `$ancestors` by default: called once per record page, for a tree the address does not show. Trail, breadcrumbs schema and the `ancestors` variable use its answer.
- `Resource::reorderable(): ?string`, null by default (Filament's name): the column that keeps the list's order.
- `ReorderRecords::handle(HataUser $actor, Resource $resource, string $locale, int $id, int $to): void`.
- `@stack('head')` in the built-in site layout, after Hata's own styles.

- [x] **Step 1: failing tests for the four small ones**

```php
it('asks a relationship repeater for its fewest rows', ...);
// minItems(1) before and after relationship(); saving with no rows → ValidationException with key children.sizes; nothing stored
it('draws a record with the resource\'s own view when the theme has none', ...);
// publicView() 'fixtures::own' is drawn; with a theme's resources.<key>.show the theme's wins; null draws hata::site.resource
it('lets a resource complete the trail', ...);
// getPublicAncestors() prepends one record; breadcrumbs = [list, prepended, ancestor, record], same in the JSON-LD
it('prints what a view pushes to the head', ...);
```

- [x] **Step 2:** `vendor/bin/pest --compact tests/Feature/Resources/HasManyRowsTest.php tests/Feature/Resources/PublicPageTest.php`: the new ones fail.
- [x] **Step 3: implement them**, run again, all pass. Commit.
- [x] **Step 4: failing tests for the order**

```php
it('moves a record and numbers the list 1..n', ...);          // [A,B,C], C to 0 → C,A,B = 1,2,3
it('gives every translation of a record the same place', ...); // the whole translation_group gets the number
it('needs edit on the resource', ...);                         // AuthorizationException, order unchanged
it('refuses a record the user\'s query does not show', ...);
it('offers the order only for a whole list', ...);             // hidden with a search, a filter, the Trash tab or over 200 records
```

- [x] **Step 5: implement.** A "Reorder" button in the list's toolbar turns the mode on: one language (the list's, else the default one), every record on one page, sorted by the column, a handle and up/down buttons on each row through the shared drag (`sortableRows({action: 'moveTo', byId: true})`). Each drop is one request; the action locks the listed rows in key order, then writes only the numbers that changed. Without the mode the list costs nothing more.
- [x] **Step 6:** the tests pass; the browser test drags a row and moves one by keyboard (`npm run build` first, commit `dist/`).
- [x] **Step 7:** specs, guide, decision, roadmap. PHPStan and Pint clean. Commit.
- [x] **Step 8:** the full suite on SQLite, MySQL and PostgreSQL, and the browser suite. **Stop: the owner's yes to merge, push and tag v0.42.0.**

---

### Task 2: the package, its plugin, categories

**Files:** `composer.json`, `phpunit.xml`, `phpstan.neon`, `pint.json`, `testbench.yaml`, `.gitattributes`, `.github/workflows/tests.yml` (light, as Hata's: Pint, PHPStan, SQLite on PHP 8.5), `config/hata-shop.php`, the provider, the plugin, `Shop`, `Category`, `HasPosition`, `CategoryTree`, `CategoryResource`, migration `create_shop_categories_table`, lang files, `workbench/`, `tests/{Pest,TestCase}.php`
- Test: `tests/Feature/{PluginTest,CategoryTest,TranslationParityTest}.php`

Changed while building: v0.42.0 was on Packagist before the package was started, so no local path repository was needed. `CategoryTree::branchIds()` was added: the whole branch with drafts and the trash, where a category may not be moved. A draft parent is left out of `parents()`, those above it stay, as in Hata's own trail.

**Interfaces (produces):**
- Config: `currency` `'UAH'`; `catalog_bases` `['en' => 'catalog', 'uk' => 'kataloh', 'ru' => 'katalog']`; `resources` `['categories' => CategoryResource::class, 'products' => ProductResource::class]`.
- `Shop::resource(string $name): class-string<Resource>`: the configured class, refused with an `InvalidArgumentException` unless it is the package's or a subclass.
- `ShopPlugin::make(): static`, `getId()` = `'shop'`.
- `shop_categories`: `id`, `parent_id` (nullable, self, `nullOnDelete`), `title`, `description` (text, nullable), `image_id` (nullable), `position` (unsigned int, default 0, indexed), `search_index`, `translatable()`, `publishable()`, `sluggable()`, `softDeletes()`, timestamps.
- `Category::parent(): BelongsTo`, `Category::children(): HasMany`.
- `CategoryTree::subtreeIds(Category $category): Illuminate\Database\Query\Builder` (the category and every **public** one below it, as a subquery) and `CategoryTree::parents(Category $category): Collection` (public ones, root first, one query). Both are one `with recursive` joined by `union`, not `union all`, so a loop ends.

- [x] **Step 1: failing tests**

```php
it('shows nothing in a panel that does not list the plugin', ...);
it('adds the group and the categories to a panel that does', ...);
it('replaces a resource by the site\'s subclass, and refuses another class', ...);
it('puts a new category last, and a translation in its group\'s place', ...);
it('answers a subcategory at a flat address', ...);              // /en/catalog/cereals, never /en/catalog/food/cereals
it('refuses a category under itself or below itself', ...);      // error on data.parent_id
it('survives a loop already in the table', ...);                 // subtreeIds() and parents() end
it('shares the picture and the place between languages', ...);
```

- [x] **Step 2:** `vendor/bin/pest --compact`: they fail.
- [x] **Step 3: implement.** Form: title, parent (a relationship `Select`, searchable), description, picture aside (`shared()`). `reorderable()` returns `'position'`, `defaultSort()` `['position', 'asc']`. `allowsTranslationRegrouping()` is false, as for products. Icon and menu order: products 10, categories 20.
- [x] **Step 4:** tests, PHPStan and Pint pass. Commit.

---

### Task 3: products and variants

**Files:** `Money`, `Product`, `Variant`, `ProductResource`, migrations `create_shop_products_table`, `create_shop_variants_table`, lang lines
- Test: `tests/Unit/MoneyTest.php`, `tests/Feature/{VariantsTest,ProductTest}.php`

Changed while building:
- `ProductResource::publicAddress()` came with this task, so products get their slugs from the first one; the package's views, the trail and the structured data stay in Task 4.
- Names are held stricter than "two without a name": with more than one active variant each needs units or a label, and no two may have the same visible name (`Rules\DistinctVariant`, the error on the row's `label`). A nameless choice beside a named one would be a blank link.
- The list's price is `Product::priceLine()`: "from" only when the active prices differ, "Not available" without an active variant.
- A replicated product goes last (its `position` is not copied).
- `Shop::currency()`; what a visitor reads is in `lang/<locale>/shop.php` (`en`, `uk`, `ru`).

**Interfaces (produces):**
- `Money::fromDecimal(string|int $amount): self`, `->minor: int`, `->times(int $quantity): self`, `->plus(self $other): self`, `->toDecimal(): string` (`'120.50'`), `->format(?string $locale = null): string` (`NumberFormatter`; no fraction when it is zero). `fromDecimal()` works on the string and never through a float.
- `shop_products`: `category_id` (nullable in the table, `nullOnDelete`, required in the form), `title`, `summary` (text), `body` (longText), `sections` (json), `image_id`, `gallery` (json), `weight_g` (nullable unsigned int), `is_featured` (bool), `position`, and the same macros as categories.
- `shop_variants`: `product_group` (ulid, indexed), `sku` (nullable, unique), `units` (nullable unsigned int), `label` (nullable), `price`, `old_price` (nullable), `is_active` (default true), `position`, timestamps.
- `Product::category(): BelongsTo`, `Product::variants(): HasMany` (`product_group` ↔ `translation_group`, ordered by `position`, `id`), `Product::activeVariants(): Collection` and `Product::defaultVariant(): ?Variant` (both from the loaded relation).
- `Variant::name(?string $locale = null): ?string`: the `units` line, else `label`, else null; `Variant::price(): Money`, `Variant::oldPrice(): ?Money`.

- [x] **Step 1: failing tests.** The first file proves the spec's first promise:

```php
it('keeps one set of variants for every language', ...);
// create in uk; add en empty and ru copied; 2 rows in shop_variants throughout; a price changed from en is read from uk
it('gives a replicated product variants of its own, without the sku', ...);
it('deletes the variants with the last language, not before', ...);
it('asks for at least one variant', ...);                         // error children.variants
it('refuses a price with a comma, a negative one and three decimals', ...); // '120,50', '-1', '1.005' → error on children.variants.0.price
it('asks variants to differ when there is more than one', ...);   // two active rows without units and label → error; one row alone is fine
it('refuses an old price that is not higher', ...);
it('takes the first active variant as the default', ...);         // none active → null
it('names a variant by its units in each language', ...);         // 'Box of 25 packs'; uk 'Ящик, 21 упаковка', 'Ящик, 22 упаковки', 'Ящик, 25 упаковок'
it('counts money without floats', ...);                           // fromDecimal('0.10')->times(3)->minor === 30; '19.99' → 1999
```

- [x] **Step 2:** they fail.
- [x] **Step 3: implement.** Form in tabs: Main (title, category, summary, body), Variants (the `Repeater` with `relationship()->sharedByTranslations()->orderColumn('position')->minItems(1)`), Sections (a plain `Repeater`: title and `RichEditor`), Photos (gallery, shared). Aside: picture, featured, weight (all shared). One field a row outside the variants. List: picture, title, category, "from" price, state; filters by category and featured; Replicate in the rows and over the form; `reorderable()` `'position'`. The list reads its variants in one eager load.
- [x] **Step 4:** tests, PHPStan and Pint pass. Commit.

---

### Task 4: the public catalogue

**Files:** both resources (public methods), the four views, `resources/css/shop.css`, `README.md`, `docs/setup.md`, the spec
- Test: `tests/Feature/{CataloguePagesTest,ProductPageTest,CatalogueCostTest}.php`

Changed while building:
- No test for "starts no session": every page Hata finds a record for passes the `web` middleware, so an editor may see the edit link and a draft. The catalogue adds nothing to it: no cart, no Livewire, no query for either.
- The trail starts with the resource's plural, "Categories", as Hata builds it. A public name apart from the admin's needs a method in Hata.
- The stylesheet is also published under `hata-assets`, which a site publishes on every composer install; its address carries the file's hash.
- Sections are read by `Support\ProductSections`. Without pictures a product's page costs 6 queries and a category's at most 7, whatever they hold; pictures add one, those inside sections one more.
- Step 5 runs on a clean Laravel site of the owner's, not in the demo.
- The review's six findings are fixed: the guide's panel code, the site's description and picture claimed as the product's, Russian headings, the trail under a hidden category (one more query, only there), a label that reads as another variant's units, a malformed section title.

**Interfaces (produces, for themes and for the cart's plan):**
- Category page: Hata's variables and `subcategories` (public children, with `publicImage`); `records` is the products of its whole subtree, 24 a page, variants loaded.
- Product page: Hata's variables and `variants` (active ones), `variant` (`?variant=`, else the default, else null), `sections` (`list<array{title: string, html: HtmlString}>`, cleaned as Hata cleans rich text, all their pictures in one query). `body` and `gallery` come through `PublicAddress::fields()`.
- Views: `theme::resources.shop-categories.{show,list}`, `theme::resources.shop-products.show`, else `hata-shop::site.{category,catalog,product}`.

- [x] **Step 1: failing tests**

```php
it('lists the top categories at the base', ...);
it('lists the products of a category and of everything below it', ...); // three levels; 25 products → 24 and a second page
it('leaves out drafts, trash, other languages and what sits in a draft subcategory', ...);
it('shows the parent category in the trail of a flat address', ...);    // Catalogue › Food › Cereals › Product
it('selects a variant by the address and keeps the canonical clean', ...);
it('opens with the default variant for a wrong ?variant=', ...);        // another product's, inactive, 'abc', an array
it('says a product without an active variant is not available', ...);   // no price, no offers in JSON-LD
it('describes the product to search engines', ...);                     // Product, an Offer per active variant: price '120.50', priceCurrency 'UAH', url with ?variant=
it('cleans the sections', ...);                                         // a <script> stored past the form is not printed
it('lets a theme draw the product', ...);
it('starts no session', ...);
it('costs a fixed number of queries', ...);                             // 3 and 20 products, 1 and 6 variants: the same count
```

- [x] **Step 2:** they fail.
- [x] **Step 3: implement.** Views extend `hata::layouts.site`, push `shop.css` to `head`, and choose a variant by plain links (`?variant=<id>`, `aria-current` on the chosen one), so the page works without JavaScript. Buttons to buy come with the cart's plan; nothing on the page promises them.
- [x] **Step 4:** tests, PHPStan and Pint pass. `docs/setup.md`: require, list the plugin, `hata:permissions-sync`, bases, replacing a resource, the theme's views and variables. Commit.
- [x] **Step 5:** the package in `~/Herd/hata-demo` through a path repository, with invented goods in the demo's seeder (committed there only). A browser pass: phone, computer, dark, both languages, dragging the categories.
- [x] **Step 6:** the suite on MySQL and PostgreSQL (`with recursive` and the unique `sku` are where they differ).
- [ ] **Step 7:** one final review of both branches' diffs. **Stop: the owner looks at the demo; push on their yes.** No tag: `v0.1.0` comes with the whole shop.
