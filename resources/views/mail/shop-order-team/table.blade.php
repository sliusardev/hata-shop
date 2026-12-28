{{-- A new order for the team: the order at a glance, who and where, then the goods in a table. Receives $order, $items, $payment, $url, and the words. --}}
@php
    $method = $order->deliveryMethod();
    $label = 'font-size:12px;line-height:18px;color:#71717a;';
    $value = 'font-size:16px;line-height:24px;font-weight:600;color:#18181b;';
    $button = 'display:inline-block;margin:0 8px 8px 0;padding:10px 18px;border-radius:8px;font-size:14px;line-height:20px;font-weight:500;text-decoration:none;';
    $head = 'padding:8px 6px;background-color:#f4f4f5;font-size:12px;line-height:18px;font-weight:500;color:#71717a;white-space:nowrap;';
    $cell = 'padding:12px 6px;border-bottom:1px solid #e4e4e7;font-size:14px;line-height:20px;color:#18181b;';
    $tiles = [
        ['name' => __('hata-shop::orders.summary.pay'), 'value' => $order->total()->format(), 'text' => $payment],
        ['name' => __('hata-shop::orders.sections.goods'), 'value' => trans_choice('hata-shop::orders.summary.positions', $items->count()), 'text' => __('hata-shop::orders.summary.units', ['count' => $items->sum('quantity')])],
        ['name' => __('hata-shop::shop.letter.delivery'), 'value' => $method?->label() ?? $order->delivery_method ?? '—', 'text' => $order->deliveryPlace() ?? __('hata-shop::orders.summary.no_place')],
    ];
    $boxes = [
        __('hata-shop::shop.letter.buyer') => array_filter([
            __('hata-shop::shop.letter.name') => $order->name,
            __('hata-shop::shop.letter.phone') => $order->phone,
            __('hata-shop::shop.letter.email') => $order->email,
        ], filled(...)),
        $method?->label() ?? $order->delivery_method ?? __('hata-shop::shop.letter.delivery') => $order->deliveryRows(),
    ];
@endphp
<x-hata::mail.frame :heading="$subject">
    <p style="margin:0;font-size:13px;line-height:20px;color:#71717a;">{{ __('hata-shop::shop.letter.sources.'.$order->source) }} · {{ strtoupper($order->locale) }} · {{ $order->created_at?->tz(config('hata.panel.timezone'))->isoFormat('LLL') }}</p>
    @if ($intro !== '')
        <p style="margin:12px 0 0;white-space:pre-line;">{{ $intro }}</p>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0 0;border:1px solid #e4e4e7;border-radius:8px;border-collapse:separate;">
        <tr class="hata-mail-row">
            @foreach ($tiles as $tile)
                <td valign="top" width="33%" style="padding:12px 16px;box-sizing:border-box;">
                    <div style="{{ $label }}">{{ $tile['name'] }}</div>
                    <div style="{{ $value }}{{ $loop->first ? 'font-size:20px;white-space:nowrap;' : '' }}">{{ $tile['value'] }}</div>
                    <div style="{{ $label }}">{{ $tile['text'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>
    <p style="margin:20px 0 12px;font-size:20px;line-height:28px;font-weight:600;color:#18181b;">{{ $order->phone }}</p>
    @if ($url !== null)
        <a href="{{ $url }}" style="{{ $button }}border:1px solid #18181b;background-color:#18181b;color:#ffffff;">{{ __('hata-shop::shop.letter.open') }}</a>
    @endif
    @if ($order->email !== null)
        <a href="mailto:{{ $order->email }}" style="{{ $button }}border:1px solid #d4d4d8;color:#18181b;">{{ __('hata-shop::shop.letter.write') }}</a>
    @endif
    @if ($order->comment !== null)
        <div style="margin:12px 0 0;padding:12px 16px;border-radius:8px;background-color:#fef3c7;color:#18181b;">
            <strong style="font-weight:600;">{{ __('hata-shop::shop.letter.comment') }}</strong><br>{!! nl2br(e($order->comment)) !!}
        </div>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:12px 0 0;border-radius:8px;background-color:#fafafa;border:1px solid #f4f4f5;border-collapse:separate;">
        <tr class="hata-mail-row">
            @foreach ($boxes as $title => $rows)
                <td valign="top" width="50%" style="padding:12px 16px;box-sizing:border-box;">
                    <div style="margin:0 0 6px;font-size:15px;line-height:22px;font-weight:600;color:#18181b;">{{ $title }}</div>
                    @forelse ($rows as $name => $text)
                        <div style="{{ $label }}">{{ $name }}</div>
                        <div style="margin:0 0 6px;font-size:14px;line-height:20px;color:#18181b;">{{ $text }}</div>
                    @empty
                        <div style="{{ $label }}">{{ __('hata-shop::orders.summary.no_place') }}</div>
                    @endforelse
                </td>
            @endforeach
        </tr>
    </table>
    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 0;">
        <tr>
            <th align="left" style="{{ $head }}">{{ __('hata-shop::shop.letter.product') }}</th>
            <th align="center" style="{{ $head }}">{{ __('hata-shop::shop.letter.quantity') }}</th>
            <th align="right" style="{{ $head }}">{{ __('hata-shop::shop.letter.price') }}</th>
            <th align="right" style="{{ $head }}">{{ __('hata-shop::shop.letter.sum') }}</th>
        </tr>
        @foreach ($items as $item)
            <tr>
                <td valign="top" style="{{ $cell }}">
                    @if ($item->url !== null)
                        <a href="{{ url($item->url) }}" style="color:#18181b;font-weight:500;">{{ $item->title }}</a>
                    @else
                        <span style="font-weight:500;">{{ $item->title }}</span>
                    @endif
                    <div style="{{ $label }}">{{ implode(' · ', array_filter([$item->variant_name, $item->sku])) }}</div>
                </td>
                <td align="center" valign="top" style="{{ $cell }}font-weight:600;">{{ $item->quantity }}</td>
                <td align="right" valign="top" style="{{ $cell }}white-space:nowrap;">{{ $item->unitPrice()->format() }}</td>
                <td align="right" valign="top" style="{{ $cell }}font-weight:600;white-space:nowrap;">{{ $item->total()->format() }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="2" style="padding:14px 6px 0;font-size:16px;font-weight:600;">{{ __('hata-shop::shop.letter.total') }}</td>
            <td colspan="2" align="right" style="padding:14px 6px 0;font-size:20px;font-weight:600;white-space:nowrap;">{{ $order->total()->format() }}</td>
        </tr>
    </table>
    @if ($outro !== '')
        <p style="margin:20px 0 0;white-space:pre-line;">{{ $outro }}</p>
    @endif
</x-hata::mail.frame>
