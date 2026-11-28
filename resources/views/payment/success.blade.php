@extends('layouts.customer')
@section('content')

    <div class="row justify-content-center">
        <div class="col-md-6 text-center mt-5">
            <i class="fas {{ $confirmed ? 'fa-check-circle text-success' : 'fa-clock text-warning' }}" style="font-size: 80px;" aria-hidden="true"></i>
            <h2 class="mt-4 fw-bold">{{ $confirmed ? 'Thanh toán đã được xác nhận' : ($requiresReview ? 'Thanh toán cần đối soát' : 'Đang xác minh thanh toán') }}</h2>
            <p class="text-muted fs-5">Mã giao dịch: <strong>{{ $orderCode ?? 'Chưa có' }}</strong></p>
            <p class="text-muted">{{ $confirmed ? 'Hệ thống đã ghi nhận khoản thanh toán của bạn.' : ($requiresReview ? 'Khoản thu đã được ghi nhận. Vui lòng liên hệ quản lý để đối soát.' : 'Vui lòng kiểm tra hóa đơn sau khi giao dịch được xác nhận.') }}</p>

            @if($activatedContractId)
                <div class="alert alert-success mt-4" role="status">
                    <strong>Hợp đồng đã có hiệu lực</strong>
                    <p class="mb-0 mt-2">Tiền cọc đã được thanh toán đầy đủ. Bạn có thể xem hợp đồng và thông tin phòng thuê.</p>
                </div>
                <a href="{{ route(auth()->user()->hasRole('admin') ? 'admin.contracts.show' : 'tenant.contracts.show', $activatedContractId) }}" class="btn btn-success btn-round mt-4 px-4">Xem hợp đồng</a>
            @endif

            @if($canCheckPayment)
                <a href="{{ route('payment.success', ['orderCode' => $orderCode]) }}" class="btn btn-outline-primary btn-round mt-4 px-4">Kiểm tra lại thanh toán</a>
                @if($retryUrl)
                    <p class="small text-muted mt-3" role="status">Trang sẽ tự cập nhật khi thanh toán được xác nhận.</p>
                    <script>
                        window.setTimeout(() => window.location.replace(@json($retryUrl)), 5000);
                    </script>
                @endif
            @endif
            
            <a href="{{ route('home') }}" class="btn btn-primary btn-round mt-4 px-4">Về trang chủ</a>
            @if(auth()->check() && auth()->user()->hasRole('admin'))
                <a href="{{ route('admin.invoices.index') }}" class="btn btn-secondary btn-round mt-4 px-4">Quản lý Hóa Đơn</a>
            @elseif(auth()->check() && auth()->user()->hasRole('tenant'))
                <a href="{{ route('tenant.invoices.index') }}" class="btn btn-secondary btn-round mt-4 px-4">Hóa Đơn Của Tôi</a>
            @endif
        </div>
    </div>
@endsection
