@props(['booking'])
@php
    $rentalContract = $booking->contract;
    $active = $rentalContract?->status === 'active';
    $steps = [
        'Hồ sơ CCCD' => $booking->hasUploadedDocuments(),
        'Ký hợp đồng' => $booking->isSigned(),
        'Thanh toán cọc' => (bool) $booking->deposit_paid_at,
        'Hợp đồng có hiệu lực' => $active,
    ];
@endphp
<section class="card card-round mb-4" aria-label="Tiến độ thủ tục thuê">
    <div class="card-body">
        <h2 class="h5 mb-3">{{ $active ? 'Đã hoàn tất thủ tục thuê' : 'Tiến độ thủ tục thuê' }}</h2>
        <ol class="row g-3 list-unstyled mb-3">
            @foreach($steps as $label => $done)
            <li class="col-12 col-sm-6 col-xl-3">
                <i class="fas {{ $done ? 'fa-check-circle text-success' : 'fa-clock text-muted' }} me-1" aria-hidden="true"></i>
                {{ $label }} <span class="small {{ $done ? 'text-success' : 'text-muted' }}">({{ $done ? 'Đã xong' : 'Chưa xong' }})</span>
            </li>
            @endforeach
        </ol>
        @if($active)
        <p class="text-success mb-0">Hợp đồng đã có hiệu lực. Bạn có thể sử dụng các tiện ích dành cho người thuê.</p>
        @elseif($booking->isFinalized() || !$booking->isWithinHold())
        <p class="text-danger mb-0">Yêu cầu đã kết thúc hoặc hết hạn giữ phòng. Vui lòng liên hệ quản lý để kiểm tra.</p>
        @elseif(auth()->id() === $booking->user_id)
        <a href="{{ route(!$booking->hasUploadedDocuments() ? 'booking.documents.edit' : (!$booking->isSigned() ? 'booking.sign.create' : 'booking.deposit.show'), $booking) }}" class="btn btn-primary btn-sm">
            {{ !$booking->hasUploadedDocuments() ? 'Bổ sung hồ sơ' : (!$booking->isSigned() ? 'Ký hợp đồng' : 'Kiểm tra thanh toán cọc') }}
        </a>
        @else
        <p class="text-muted mb-0">Người thuê cần hoàn tất các bước còn thiếu.</p>
        @endif
    </div>
</section>
