{{-- The goods of an order: two columns, the quantity under the title, so a phone needs no rules of its own. --}}
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 0;">
    @foreach ($items as $item)
        <tr>
            <td valign="top" style="padding:10px 12px 10px 0;border-bottom:1px solid #e4e4e7;font-size:15px;line-height:22px;">
                @if ($item->url !== null)
                    <a href="{{ url($item->url) }}" style="color:#18181b;font-weight:500;">{{ $item->title }}</a>
                @else
                    <span style="font-weight:500;">{{ $item->title }}</span>
                @endif
                <br><span style="font-size:13px;color:#71717a;">{{ implode(' · ', array_filter([$item->variant_name, $item->sku])) }}</span>
                <br><span style="font-size:13px;color:#71717a;">{{ $item->quantity }} × {{ $item->unitPrice()->format() }}</span>
            </td>
            <td align="right" valign="top" style="padding:10px 0;border-bottom:1px solid #e4e4e7;font-size:15px;line-height:22px;font-weight:500;white-space:nowrap;">{{ $item->total()->format() }}</td>
        </tr>
    @endforeach
    <tr>
        <td style="padding:14px 12px 0 0;font-size:16px;font-weight:600;">{{ __('hata-shop::shop.letter.total') }}</td>
        <td align="right" style="padding:14px 0 0;font-size:16px;font-weight:600;white-space:nowrap;">{{ $order->total()->format() }}</td>
    </tr>
</table>
