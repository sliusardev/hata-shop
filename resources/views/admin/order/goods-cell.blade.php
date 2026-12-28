{{-- What was ordered, in the list: the first pictures, the first title and how many more. Receives $record, an Order. --}}
@php
    $first = $record->items->first();
    $more = $record->items->count() - 1;
@endphp
@if ($first !== null)
    <span class="flex items-center gap-3" data-test="order-goods-cell">
        <span class="flex shrink-0 gap-1">
            @foreach ($record->items->take(3) as $item)
                @include('hata-shop::admin.order.picture', ['size' => 'size-10'])
            @endforeach
        </span>
        <span class="min-w-0">
            <span class="block max-w-56 truncate text-zinc-900 dark:text-white" title="{{ $first->title }}">{{ $first->title }}</span>
            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ implode(' · ', array_filter([$more > 0 ? __('hata-shop::orders.summary.more', ['count' => $more]) : null, __('hata-shop::orders.summary.units', ['count' => $record->items->sum('quantity')])])) }}</span>
        </span>
    </span>
@endif
