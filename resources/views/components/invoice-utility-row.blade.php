@props(['invoice', 'kind', 'label', 'unit', 'icon'])
@php
    $fee = (float) $invoice->{$kind.'_fee'};
    $usage = (float) $invoice->{$kind.'_usage'};
    $old = (float) $invoice->{$kind.'_old'};
    $new = (float) $invoice->{$kind.'_new'};
    $rate = $usage > 0 ? $fee / $usage : null;
@endphp
@if($fee > 0 || $usage > 0)
<tr>
    <td>
        <i class="fas {{ $icon }} me-1" aria-hidden="true"></i> {{ $label }}
        <div class="ops-utility-details">
            @if($usage > 0)
                <span>Chỉ số cũ: {{ number_format($old, 2, ',', '.') }}</span>
                <span>Chỉ số mới: {{ number_format($new, 2, ',', '.') }}</span>
                <span>Tiêu thụ: {{ number_format($usage, 2, ',', '.') }} {{ $unit }}</span>
                <span>Đơn giá bình quân: {{ number_format($rate, $rate == round($rate) ? 0 : 2, ',', '.') }} đ/{{ $unit }}</span>
            @else
                <span>Hóa đơn chưa lưu lượng tiêu thụ.</span>
            @endif
        </div>
    </td>
    <td class="text-end fw-semibold align-middle">{{ number_format($fee, 0, ',', '.') }}đ</td>
</tr>
@endif
