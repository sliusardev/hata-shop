{{-- A line's picture, square, or an icon in its place. Receives $item, an OrderItem, and $size, a Tailwind size. --}}
@php($picture = $item->picture())
@if ($picture !== null)
    <img src="{{ $picture->thumbUrl() ?? $picture->url() }}" alt="" loading="lazy" class="{{ $size }} shrink-0 rounded-lg border border-zinc-200 bg-white object-cover dark:border-zinc-700" />
@else
    <span class="{{ $size }} flex shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 text-zinc-400 dark:border-zinc-700 dark:bg-zinc-800" aria-hidden="true"><flux:icon.photo variant="mini" /></span>
@endif
