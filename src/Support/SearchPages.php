<?php

namespace HataShop\Support;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\Resources\PublicResourceRecords;
use Hata\Support\Resources\ResourceImages;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use HataShop\Filters\GoodsFilter;
use HataShop\Resources\ProductResource;
use HataShop\Search\GoodsSearch;
use HataShop\Shop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The search of goods (`/search?q=`), with the filters and orders of a category. Its results are not for search engines.
 */
final class SearchPages extends BasePages
{
    private const int LENGTH = 100;

    public function __construct()
    {
        parent::__construct('shop-search');
    }

    protected function basesKey(): string
    {
        return 'search_bases';
    }

    /**
     * Null while the search is switched off, and in a language without an address for it.
     */
    public function searchUrl(string $locale): ?string
    {
        return Hata::features()->active('goods-search') ? $this->url($locale) : null;
    }

    public function lookup(string $locale, string $base, string $rest): ?PublicLookup
    {
        return $rest === '' && Hata::features()->active('goods-search') ? new PublicLookup($this, null, false, 'search') : null;
    }

    public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): PublicMatch
    {
        return PublicMatch::list($this, $lookup->list);
    }

    public function respond(PublicMatch $match, Request $request): Response
    {
        app(ContentLocales::class)->useAlternates($this->alternatesIn($this->searchUrl(...)));
        app(PageMeta::class)->setTitle(__('hata-shop::shop.search.title').' - '.site_name())->setNoindex();

        $q = self::text($request->query('q'));
        [$filter, $records] = $q === '' ? [null, null] : $this->find($q, $request);
        $views = app(ThemeViews::class);

        return $views->response($views->page('shop.search', 'hata-shop::site.search'), 'hata-shop::site.search', [
            'q' => $q,
            'filter' => $filter,
            'records' => $records,
            'catalogueUrl' => list_url(app(Shop::resource('categories'))->key()),
        ]);
    }

    /**
     * @return array{GoodsFilter|null, LengthAwarePaginator<int, Model>|null}
     */
    private function find(string $q, Request $request): array
    {
        $products = app(Resources::class)->byClass(Shop::resource('products'));

        if (! $products instanceof ProductResource) {
            return [null, null];
        }

        $locale = content_language()->code;
        $search = app(GoodsSearch::class);
        $goods = $products->getPublicGoodsQuery();
        $goods->where($goods->qualifyColumn('locale'), $locale)->whereNotNull($goods->qualifyColumn('path'));
        $search->narrow($goods, $q);

        $filter = new GoodsFilter($goods, null, (string) $this->searchUrl($locale), GoodsFilter::configured(), $request->query->all(), ['q' => $q]);
        $query = $filter->apply((clone $goods)->with('variants'));

        if ($filter->sort === 'default') {
            $search->order($query, $q);
        }

        $records = PublicResourceRecords::inLanguage($products, $query, $locale)->paginate($products->publicPerPage())->withQueryString();
        app(ResourceImages::class)->load([[$products, $records->items()]]);

        return [$filter, $records];
    }

    /**
     * What was typed as words with a space between them, cut to a sensible length.
     */
    private static function text(mixed $q): string
    {
        $text = is_string($q) ? (string) preg_replace('/[\s\p{C}]+/u', ' ', mb_scrub($q, 'UTF-8')) : '';

        return trim(mb_substr(trim($text), 0, self::LENGTH));
    }
}
