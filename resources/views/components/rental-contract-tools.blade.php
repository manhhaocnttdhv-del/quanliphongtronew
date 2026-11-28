@props(['contract'])
@php
    $admin = auth()->user()->hasRole('admin');
    $prefix = $admin ? 'admin' : 'tenant';
    $history = $contract->renewals()->get();
@endphp
<div class="card mb-4"><div class="card-body">
    <h2 class="h5 mb-3">Quản lý lưu trú</h2>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route($prefix.'.residents.index', $contract) }}" class="btn btn-outline-secondary"><i class="fas fa-users me-1" aria-hidden="true"></i> Người ở cùng</a>
        @if($admin || $contract->status === 'active')<a href="{{ route($prefix.'.equipment.index', ['room_id'=>$contract->room_id]) }}" class="btn btn-outline-secondary"><i class="fas fa-cubes me-1" aria-hidden="true"></i> Thiết bị trong phòng</a>@endif
        <a href="{{ route($prefix.'.handovers.index', ['contract_id'=>$contract->id]) }}" class="btn btn-outline-secondary">Biên bản bàn giao</a>
        @if($admin && $contract->status === 'active')
            <a href="{{ route('admin.handovers.create', [$contract,'kind'=>'checkin']) }}" class="btn btn-outline-primary">Lập biên bản nhận phòng</a>
            <a href="{{ route('admin.handovers.create', [$contract,'kind'=>'checkout']) }}" class="btn btn-outline-primary">Lập biên bản trả phòng</a>
        @elseif(!$admin && $contract->status === 'active' && $contract->end_date->gte(today()))
            <a href="{{ route('tenant.renewals.create', $contract) }}" class="btn btn-primary">Yêu cầu gia hạn</a>
        @endif
    </div>
    @if($history->count())
    <h3 class="h6 mt-4">Lịch sử gia hạn</h3>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Yêu cầu</th><th>Thời hạn mới</th><th>Giá mới / Ngày áp dụng</th><th>Trạng thái</th></tr></thead><tbody>
        @foreach($history as $renewal)<tr><td><a href="{{ route($prefix.'.renewals.show', $renewal) }}">#{{ $renewal->id }}</a></td><td>{{ ($renewal->new_end_date ?? $renewal->requested_end_date)->format('d/m/Y') }}</td><td>@if($renewal->effective_on){{ number_format($renewal->new_monthly_price,0,',','.') }} đ · {{ $renewal->effective_on->format('d/m/Y') }}@else—@endif</td><td><x-rental-status :status="$renewal->status" :labels="\App\Models\ContractRenewal::STATUSES" /></td></tr>@endforeach
    </tbody></table></div>
    @endif
</div></div>
