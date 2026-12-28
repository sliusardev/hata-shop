{{-- What was ordered, as it was then: the picture and the links are the product's now. Receives $record, an Order. --}}
@php
    $products = app(Hata\Resources\Resources::class)->byClass(HataShop\Shop::resource('products'));
    $viewer = auth()->user();
    $record?->loadMissing(['items.variant:id,product_group', 'items.variant.products.image']);
@endphp
<div data-test="order-goods">
    <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
        @foreach ($record?->items ?? [] as $item)
            @php
                $product = $item->product();
                $edits = $product !== null && ! $product->trashed() && $products !== null && $viewer instanceof Hata\Contracts\HataUser && $products->allows('view', $viewer, $product);
            @endphp
            <li class="flex items-start gap-4 py-4 first:pt-0" data-test="order-line-{{ $item->id }}">
                @include('hata-shop::admin.order.picture', ['size' => 'h-16 w-16'])
                <div class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:gap-4">
                    <div class="min-w-0 flex-1">
                        @if ($item->url !== null)
                            <a href="{{ $item->url }}" target="_blank" rel="noopener" class="font-medium break-words text-zinc-900 hover:underline dark:text-white">{{ $item->title }} <flux:icon.arrow-top-right-on-square variant="micro" class="inline text-zinc-400" /></a>
                        @else
                            <span class="font-medium break-words text-zinc-900 dark:text-white">{{ $item->title }}</span>
                        @endif
                        <flux:text size="sm" class="mt-1">{{ implode(' · ', array_filter([$item->variant_name, $item->sku])) }}</flux:text>
                        @if ($edits)
                            <flux:link :href="$products->getUrl('edit', ['record' => $product->id])" wire:navigate class="mt-1 text-sm">{{ __('hata-shop::orders.goods.edit') }}</flux:link>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-col">
                        <span class="font-semibold sm:ms-auto whitespace-nowrap tabular-nums text-zinc-900 dark:text-white">{{ $item->total()->format() }}</span>
                        <span class="mt-1 text-sm whitespace-nowrap sm:ms-auto tabular-nums text-zinc-500 dark:text-zinc-400"><strong class="text-zinc-900 dark:text-white">{{ $item->quantity }}</strong> × {{ $item->unitPrice()->format() }}</span>
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
    <div class="flex items-center justify-between gap-4 border-t border-zinc-200 pt-4 dark:border-zinc-700">
        <flux:heading>{{ __('hata-shop::orders.total') }}</flux:heading>
        <span class="text-2xl font-semibold whitespace-nowrap tabular-nums text-zinc-900 dark:text-white">{{ $record?->total()->format() }}</span>
    </div>
</div>
