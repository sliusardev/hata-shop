{{--
    A product. A variant is chosen by a plain link (?variant=<id>), so the page works without JavaScript.
    Receives Hata's variables of a record's page, $variants (those sold), $variant (the chosen one, null when nothing is
    sold) $characteristics (code, name, value, colors) $sections (title, html) and $related (products). Makes no query. A theme's own: resources/shop-products/show.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@section('strip')
    @include('hata::partials.site.preview-strip')
@endsection

@section('page')
    <article class="shop">
        @include('hata-shop::site.partials.view-item')
        @include('hata-shop::site.partials.cart-link')
        @include('hata::partials.site.breadcrumbs')

        <div @class(['shop-product', 'shop-product-plain' => $pictures === []])>
            @if ($pictures !== [])
                <div class="shop-pictures">
                    <img
                        src="{{ $pictures[0]->url() }}"
                        @if ($pictures[0]->width !== null && $pictures[0]->height !== null)
                            width="{{ $pictures[0]->width }}"
                            height="{{ $pictures[0]->height }}"
                        @endif
                        alt="{{ $pictures[0]->altFor(app()->getLocale()) ?: $record->title }}"
                        fetchpriority="high"
                    >
                    @if (count($pictures) > 1)
                        <ul class="shop-thumbs" aria-label="{{ __('hata-shop::shop.pictures') }}">
                            @foreach ($pictures as $picture)
                                <li><a href="{{ $picture->url() }}"><img src="{{ $picture->thumbUrl() ?? $picture->url() }}" alt="{{ $picture->altFor(app()->getLocale()) ?: $record->title }}" loading="lazy" decoding="async"></a></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <div class="shop-facts">
                <div class="shop-head">
                    <h1 class="shop-title">{{ $record->title }}</h1>
                    @include('hata::partials.site.edit-link')
                </div>

                @if (filled($record->summary))
                    <p class="shop-lead">{{ $record->summary }}</p>
                @endif

                @if ($variant === null)
                    <p class="shop-price shop-muted">{{ __('hata-shop::shop.unavailable') }}</p>
                @else
                    <p class="shop-price">
                        <span>{{ $variant->price()->format() }}</span>
                        @if ($variant->oldPrice() !== null)
                            <del><span class="shop-hidden">{{ __('hata-shop::shop.old_price') }}: </span>{{ $variant->oldPrice()->format() }}</del>
                        @endif
                    </p>

                    @if ($variants->count() > 1)
                        <nav class="shop-variants" aria-label="{{ __('hata-shop::shop.choose') }}">
                            @foreach ($variants as $choice)
                                <a href="{{ $record->publicUrl() }}?variant={{ $choice->id }}" @if ($choice->is($variant)) aria-current="true" @endif>
                                    <span>{{ $choice->name() }}</span>
                                    <span class="shop-muted">{{ $choice->in_stock ? $choice->price()->format() : __('hata-shop::shop.out_of_stock') }}</span>
                                </a>
                            @endforeach
                        </nav>
                    @elseif ($variant->name() !== null)
                        <p>{{ $variant->name() }}</p>
                    @endif
                @endif

                @include('hata-shop::site.partials.buy')

                @if ($record->weight_g !== null)
                    <p class="shop-muted">{{ __('hata-shop::shop.weight', ['grams' => $record->weight_g]) }}</p>
                @endif
            </div>
        </div>

        @if ($characteristics !== [])
            <section class="shop-text">
                <h2>{{ __('hata-shop::shop.characteristics.title') }}</h2>
                <dl class="shop-characteristics">
                    @foreach ($characteristics as $fact)
                        <div><dt>{{ $fact->name }}</dt><dd>@foreach ($fact->colors as $color)<span class="shop-swatch" style="background: {{ $color }}"></span>@endforeach{{ $fact->value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endif

        @foreach ($fields as $field)
            @if ($field['name'] === 'body')
                <div class="shop-text rich-text-content">{{ $field['value'] }}</div>
            @endif
        @endforeach

        @foreach ($sections as $section)
            <section class="shop-text">
                <h2>{{ $section['title'] }}</h2>
                <div class="rich-text-content">{{ $section['html'] }}</div>
            </section>
        @endforeach

        @if ($related->isNotEmpty())
            <section class="shop-more">
                <h2>{{ __('hata-shop::shop.related') }}</h2>
                <ul class="shop-grid">
                    @foreach ($related as $product)
                        @include('hata-shop::site.partials.product-card', ['filter' => null])
                    @endforeach
                </ul>
            </section>
        @endif
    </article>

    @if ($variant?->in_stock && hata_feature('quick-order') && HataShop\Shop::sells())
        @include(app(Hata\Themes\ThemeViews::class)->page('shop.quick-order', 'hata-shop::site.quick-order'))
    @endif
@endsection
