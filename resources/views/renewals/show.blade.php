<x-app-layout>
    <x-slot name="header">Yêu cầu gia hạn #{{ $renewal->id }}</x-slot>
    @php
        $admin = auth()->user()->hasRole('admin');
        $prefix = $admin ? 'admin' : 'tenant';
        $nextDay = $renewal->previous_end_date->copy()->addDay();
        $effective = $nextDay->day === 1 ? $nextDay : $nextDay->copy()->addMonthNoOverflow()->startOfMonth();
    @endphp
    @include('admin.operations.errors')
    <div class="d-flex align-items-center flex-wrap gap-2 mb-4">
        <a class="btn btn-outline-secondary" href="{{ route($prefix.'.renewals.index') }}">Danh sách gia hạn</a>
        <a class="btn btn-outline-secondary" href="{{ route($prefix.'.contracts.show', $renewal->contract) }}">Hợp đồng #{{ $renewal->contract_id }}</a>
        <x-rental-status :status="$renewal->status" :labels="\App\Models\ContractRenewal::STATUSES" />
    </div>
    <div class="card"><div class="card-header"><h2 class="card-title">Nội dung yêu cầu</h2></div><div class="card-body">
        <p><strong>{{ $renewal->contract->tenant->user->name }}</strong> · {{ $renewal->contract->room->house->name }} / {{ $renewal->contract->room->name }}</p>
        <dl class="row mb-0">
            <dt class="col-sm-4">Thời hạn trước gia hạn</dt><dd class="col-sm-8">{{ $renewal->previous_end_date->format('d/m/Y') }}</dd>
            <dt class="col-sm-4">Giá trước gia hạn</dt><dd class="col-sm-8">{{ number_format($renewal->previous_monthly_price, 0, ',', '.') }} đ/tháng</dd>
            <dt class="col-sm-4">Muốn gia hạn đến</dt><dd class="col-sm-8">{{ $renewal->requested_end_date->format('d/m/Y') }}</dd>
            <dt class="col-sm-4">Ngày yêu cầu</dt><dd class="col-sm-8">{{ $renewal->created_at->format('d/m/Y H:i') }}</dd>
            <dt class="col-sm-4">Lời nhắn người thuê</dt><dd class="col-sm-8 text-break">{{ $renewal->tenant_note ?: '—' }}</dd>
        </dl>
    </div></div>
    @if($renewal->reviewed_at)
    <div class="card"><div class="card-header"><h2 class="card-title">Phản hồi của quản lý</h2></div><div class="card-body">
        <p class="text-muted small">{{ $renewal->reviewer?->name }} · {{ $renewal->reviewed_at->format('d/m/Y H:i') }}</p>
        @if($renewal->new_end_date)
        <div class="row g-3 mb-3"><div class="col-md-4"><span class="d-block text-muted">Gia hạn đến</span><strong>{{ $renewal->new_end_date->format('d/m/Y') }}</strong></div><div class="col-md-4"><span class="d-block text-muted">Giá đề xuất</span><strong>{{ number_format($renewal->new_monthly_price, 0, ',', '.') }} đ/tháng</strong></div><div class="col-md-4"><span class="d-block text-muted">Áp dụng giá từ</span><strong>{{ $renewal->effective_on->format('d/m/Y') }}</strong></div></div>
        @endif
        <p class="mb-0 text-break" style="white-space:pre-line">{{ $renewal->admin_note ?: 'Không có ghi chú thêm.' }}</p>
    </div></div>@endif
    @if($admin && $renewal->status === 'pending')
    <div class="card"><div class="card-header"><h2 class="card-title">Duyệt yêu cầu</h2></div><div class="card-body">
        <form method="POST" action="{{ route('admin.renewals.review', $renewal) }}" data-submit-state>
            @csrf<input type="hidden" name="decision" value="offer">
            <div class="row g-3 mb-3">
                <div class="col-md-6"><label for="new_end_date" class="form-label">Ngày kết thúc mới *</label><input id="new_end_date" name="new_end_date" type="date" min="{{ $effective->toDateString() }}" value="{{ old('new_end_date', $renewal->requested_end_date->toDateString()) }}" class="form-control" required></div>
                <div class="col-md-6"><label for="new_monthly_price" class="form-label">Giá thuê mới (đ/tháng) *</label><input id="new_monthly_price" name="new_monthly_price" type="text" data-number-input data-min="0" data-max="99999999999" inputmode="numeric" value="{{ old('new_monthly_price', $renewal->previous_monthly_price) }}" class="form-control" required></div>
                <div class="col-12"><label for="admin_note" class="form-label">Ghi chú điều khoản</label><textarea id="admin_note" name="admin_note" rows="3" maxlength="2000" class="form-control">{{ old('admin_note') }}</textarea></div>
            </div>
            <p class="small text-muted">Giá mới áp dụng từ đầu kỳ {{ $effective->format('m/Y') }} ({{ $effective->format('d/m/Y') }}). Khoảng thời gian trước đó giữ giá cũ. Hệ thống chỉ cập nhật hợp đồng sau khi người thuê đồng ý.</p>
            <button class="btn btn-primary"><span data-submit-label>Gửi điều khoản để người thuê xác nhận</span></button>
        </form>
        <details class="mt-4"><summary>Từ chối yêu cầu</summary><form method="POST" action="{{ route('admin.renewals.review', $renewal) }}" class="mt-3">
            @csrf<input type="hidden" name="decision" value="reject"><label for="reject_note" class="form-label">Lý do từ chối *</label><textarea id="reject_note" name="admin_note" class="form-control mb-3" rows="2" maxlength="2000" required></textarea><button class="btn btn-outline-danger">Từ chối gia hạn</button>
        </form></details>
    </div></div>
    @elseif(!$admin && $renewal->status === 'offered')
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('tenant.renewals.respond', $renewal) }}" data-submit-state>
            @csrf<input type="hidden" name="decision" value="accept">
            <label class="d-flex gap-2 mb-3 align-items-start"><input type="checkbox" name="confirmed" value="1" class="mt-1" required><span>Tôi đồng ý gia hạn đến {{ $renewal->new_end_date->format('d/m/Y') }}, giá {{ number_format($renewal->new_monthly_price, 0, ',', '.') }} đ/tháng từ {{ $renewal->effective_on->format('d/m/Y') }} và các điều khoản quản lý đã gửi.</span></label>
            <button class="btn btn-primary"><span data-submit-label>Đồng ý & gia hạn hợp đồng</span></button>
        </form>
    </div></div>
    @endif
    @if(!$admin && in_array($renewal->status, ['pending','offered']))
    <form method="POST" action="{{ route('tenant.renewals.respond', $renewal) }}">@csrf<input type="hidden" name="decision" value="cancel"><button class="btn btn-outline-danger">Huỷ yêu cầu gia hạn</button></form>
    @endif
    @if($renewal->accepted_at)<div class="alert alert-success">Người thuê đã xác nhận lúc {{ $renewal->accepted_at->format('d/m/Y H:i') }}. Hợp đồng được gia hạn đến {{ $renewal->new_end_date->format('d/m/Y') }}.</div>@endif
    @if($renewal->cancelled_at)<p class="text-muted">Đã huỷ lúc {{ $renewal->cancelled_at->format('d/m/Y H:i') }}.</p>@endif
</x-app-layout>
