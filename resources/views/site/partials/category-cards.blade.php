{{-- Categories as cards. Receives $categories, each with its publicImage. Makes no query. --}}
<ul class="shop-grid shop-grid-categories">
    @foreach ($categories as $category)
        <li>
            <a href="{{ $category->publicUrl() }}" class="shop-card shop-card-category">
                @if ($category->publicImage)
                    <img src="{{ $category->publicImage->thumbUrl() ?? $category->publicImage->url() }}" alt="" loading="lazy" decoding="async">
                @endif
                <span class="shop-card-title">{{ $category->title }}</span>
            </a>
        </li>
    @endforeach
</ul>
