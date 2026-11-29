<x-app-layout>
    <x-slot name="header">Biên bản #{{ $handover->id }} · {{ \App\Models\RoomHandover::KINDS[$handover->kind] }}</x-slot>
    @php
        $admin = auth()->user()->hasRole('admin');
        $prefix = $admin ? 'admin' : 'tenant';
        $snapshot = $handover->snapshot;
        $conditions = \App\Models\RoomEquipment::CONDITIONS;
        $futureHandover = $handover->handover_on->gt(today());
        $awaitingCheckoutDate = $handover->kind === 'checkout' && $futureHandover;
    @endphp
    @include('admin.operations.errors')
    <div class="d-flex gap-2 flex-wrap align-items-center mb-4">
        <a href="{{ route($prefix.'.handovers.index', ['contract_id'=>$handover->contract_id]) }}" class="btn btn-outline-secondary">Danh sách bàn giao</a>
        <a href="{{ route($prefix.'.handovers.pdf', $handover) }}" class="btn btn-outline-primary">Xuất PDF</a>
        @if($admin && $handover->status === 'draft')<a href="{{ route('admin.handovers.edit', $handover) }}" class="btn btn-primary">Sửa bản nháp</a>@endif
        <x-rental-status :status="$handover->status" :labels="\App\Models\RoomHandover::STATUSES" />
    </div>
    @if($handover->supersedes_id)<p class="text-muted small">Biên bản thay thế cho #{{ $handover->supersedes_id }}.</p>@endif
    <div class="card"><div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Phòng / Chi nhánh</dt><dd class="col-sm-9">{{ $snapshot['room'] }} / {{ $snapshot['house'] }}</dd>
            <dt class="col-sm-3">Địa chỉ</dt><dd class="col-sm-9">{{ $snapshot['address'] }}</dd>
            <dt class="col-sm-3">Người thuê</dt><dd class="col-sm-9">{{ $snapshot['tenant'] }} · Hợp đồng #{{ $handover->contract_id }}</dd>
            <dt class="col-sm-3">Ngày bàn giao</dt><dd class="col-sm-9">{{ $handover->handover_on->format('d/m/Y') }}</dd>
            <dt class="col-sm-3">Chỉ số điện / nước</dt><dd class="col-sm-9">{{ number_format($handover->electricity_value,2,',','.') }} kWh / {{ number_format($handover->water_value,2,',','.') }} m³</dd>
            <dt class="col-sm-3">Người ở cùng lúc lập</dt><dd class="col-sm-9">{{ collect($snapshot['residents'])->pluck('name')->join(', ') ?: 'Không có người ở cùng được ghi tên' }}</dd>
        </dl>
    </div></div>
    <div class="card"><div class="card-header"><h2 class="card-title">Kiểm kê thiết bị tại thời điểm bàn giao</h2></div>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Thiết bị</th><th>Theo danh mục</th><th>Kiểm kê thực tế</th><th>Ghi chú</th></tr></thead><tbody>
            @forelse($snapshot['items'] as $item)<tr>
                <td><strong>{{ $item['name'] }}</strong><small class="d-block text-muted">{{ $item['asset_code'] }}</small></td>
                <td>{{ $item['quantity'] }} cái<small class="d-block text-muted">{{ $conditions[$item['condition']] }}</small></td>
                <td>{{ $item['observed_quantity'] }} cái<small class="d-block">{{ $conditions[$item['observed_condition']] }}</small></td>
                <td class="text-break">{{ $item['inspection_note'] ?: '—' }}</td>
            </tr>@empty<tr><td colspan="4" class="text-center text-muted py-4">Không có thiết bị được ghi nhận.</td></tr>@endforelse
        </tbody></table></div>
    </div>
    <div class="card"><div class="card-header"><h2 class="card-title">Hiện trạng & ảnh bàn giao</h2></div><div class="card-body">
        <p class="text-break" style="white-space:pre-line">{{ $handover->notes ?: 'Không có ghi chú thêm.' }}</p>
        <div class="row g-3">@forelse($handover->photos as $photo)<div class="col-6 col-md-3"><a href="{{ route('handovers.photo', [$handover,$photo]) }}" target="_blank" rel="noopener"><img src="{{ route('handovers.photo', [$handover,$photo]) }}" class="img-fluid rounded border" style="height:160px;width:100%;object-fit:cover" alt="{{ $photo->original_name }}"></a><small class="d-block text-muted text-break">{{ $photo->original_name }}</small></div>@empty<p class="text-muted">Chưa đính kèm ảnh.</p>@endforelse</div>
    </div></div>
    <div class="card"><div class="card-header"><h2 class="card-title">Xác nhận của hai bên</h2></div><div class="card-body">
        <div class="row g-3">
            <div class="col-md-6"><h3 class="h6">Quản lý</h3><p class="mb-0">{{ $handover->admin_confirmed_at ? ($snapshot['admin_confirmed_name'] ?? $handover->adminConfirmer?->name) : 'Chưa xác nhận' }}</p>@if($handover->admin_confirmed_at)<small class="text-muted">{{ $handover->admin_confirmed_at->format('d/m/Y H:i') }}</small>@endif</div>
            <div class="col-md-6"><h3 class="h6">Người thuê</h3><p class="mb-0">{{ $handover->tenant_confirmed_at ? $snapshot['tenant'] : ($handover->status === 'disputed' ? 'Đã yêu cầu điều chỉnh' : 'Chưa xác nhận') }}</p>@if($handover->responded_at)<small class="text-muted">{{ $handover->responded_at->format('d/m/Y H:i') }}</small>@endif</div>
        </div>
        @if($handover->tenant_response)<p class="border-top pt-3 mt-3 mb-0 text-break"><strong>Phản hồi người thuê:</strong> {{ $handover->tenant_response }}</p>@endif
        @if($handover->status === 'cancelled')<p class="alert alert-secondary mt-3 mb-0">Đã huỷ: {{ $handover->cancellation_reason }}</p>@endif
    </div></div>
    @if($admin && $handover->status === 'draft')
    <div class="card"><div class="card-body"><form method="POST" action="{{ route('admin.handovers.submit', $handover) }}" data-submit-state>
        @csrf<input type="hidden" name="revision" value="{{ $handover->revision }}">
        @if($futureHandover && $handover->kind === 'checkin')
            <p class="alert alert-info" role="status">Ngày nhận phòng dự kiến {{ $handover->handover_on->format('d/m/Y') }}. Có thể xác nhận và gửi trước ngày này. Thời điểm xác nhận được lưu riêng; người thuê cần xác nhận phần của họ để hoàn tất biên bản.</p>
        @elseif($awaitingCheckoutDate)
            <p class="alert alert-info" role="status">Ngày trả phòng {{ $handover->handover_on->format('d/m/Y') }} chưa đến. Chỉ xác nhận biên bản trả phòng khi ngày trả phòng đã đến.</p>
        @endif
        <label class="d-flex gap-2 align-items-start mb-3"><input type="checkbox" name="confirmed" value="1" class="mt-1" @disabled($awaitingCheckoutDate) required><span>Tôi đã kiểm tra nội dung, thiết bị, chỉ số và ảnh của biên bản. Xác nhận phía quản lý và gửi nguyên nội dung này cho người thuê.</span></label>
        <button class="btn btn-primary" @disabled($awaitingCheckoutDate)><span data-submit-label>Xác nhận & gửi cho người thuê</span></button>
    </form></div></div>
    @elseif(!$admin && $handover->status === 'awaiting_tenant')
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('tenant.handovers.respond', $handover) }}" data-submit-state>
            @csrf<input type="hidden" name="decision" value="confirm"><input type="hidden" name="digest" value="{{ $handover->digest }}">
            <label class="d-flex gap-2 align-items-start mb-3"><input type="checkbox" name="confirmed" value="1" class="mt-1" required><span>Tôi đã kiểm tra và đồng ý với danh sách thiết bị, ảnh, chỉ số và nội dung bàn giao trên.</span></label>
            <button class="btn btn-primary"><span data-submit-label>Xác nhận bàn giao</span></button>
        </form>
        <details class="mt-4"><summary>Nội dung chưa đúng? Gửi yêu cầu điều chỉnh</summary>
            <form method="POST" action="{{ route('tenant.handovers.respond', $handover) }}" class="mt-3">
                @csrf<input type="hidden" name="decision" value="dispute"><input type="hidden" name="digest" value="{{ $handover->digest }}">
                <label for="tenant_response" class="form-label">Nội dung cần điều chỉnh *</label><textarea id="tenant_response" name="tenant_response" minlength="3" maxlength="2000" rows="3" class="form-control mb-3" required>{{ old('tenant_response') }}</textarea><button class="btn btn-outline-danger">Gửi yêu cầu điều chỉnh</button>
            </form>
        </details>
    </div></div>
    @endif
    @if($admin && in_array($handover->status, ['draft','awaiting_tenant','disputed']))
    <details class="card"><summary class="card-header">Huỷ biên bản</summary><div class="card-body"><form method="POST" action="{{ route('admin.handovers.cancel', $handover) }}">
        @csrf<label for="reason" class="form-label">Lý do huỷ *</label><textarea id="reason" name="reason" minlength="5" maxlength="2000" rows="2" class="form-control mb-3" required></textarea><button class="btn btn-outline-danger">Huỷ và giữ lịch sử</button>
    </form></div></details>
    @endif
    @if($admin && in_array($handover->status, ['disputed','cancelled']))<a href="{{ route('admin.handovers.create', [$handover->contract, 'kind'=>$handover->kind]) }}" class="btn btn-primary">Lập biên bản thay thế</a>@endif
    @if($admin && $handover->kind === 'checkout' && $handover->status === 'completed' && $handover->contract->status === 'active')<a href="{{ route('admin.settlements.create', $handover->contract) }}" class="btn btn-outline-primary">Tiếp tục quyết toán trả phòng</a>@endif
</x-app-layout>
