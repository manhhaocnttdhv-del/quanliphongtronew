<x-app-layout>
    <x-slot name="header">Gia hạn hợp đồng</x-slot>
    @php($prefix = auth()->user()->hasRole('admin') ? 'admin' : 'tenant')
    @include('admin.operations.errors')
    <p class="text-muted">Theo dõi yêu cầu, điều khoản đề xuất và lịch sử gia hạn. Người thuê gửi yêu cầu từ chi tiết hợp đồng.</p>
    <form method="GET" class="d-flex gap-2 flex-wrap align-items-end mb-4">
        <div><label for="status" class="form-label">Trạng thái</label><select id="status" name="status" class="form-select"><option value="">Tất cả</option>@foreach(\App\Models\ContractRenewal::STATUSES as $value=>$label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></div>
        <button class="btn btn-outline-primary">Lọc yêu cầu</button>
        <a class="btn btn-outline-secondary" href="{{ route($prefix.'.contracts.index') }}">Danh sách hợp đồng</a>
    </form>
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Yêu cầu</th><th>Phòng / Người thuê</th><th>Hết hạn cũ</th><th>Muốn gia hạn đến</th><th>Trạng thái</th></tr></thead>
        <tbody>@forelse($renewals as $renewal)<tr>
            <td><a class="fw-bold" href="{{ route($prefix.'.renewals.show', $renewal) }}">#{{ $renewal->id }} · HĐ #{{ $renewal->contract_id }}</a><small class="d-block text-muted">{{ $renewal->created_at->format('d/m/Y H:i') }}</small></td>
            <td>{{ $renewal->contract->room->name }} · {{ $renewal->contract->room->house->name }}<small class="d-block text-muted">{{ $renewal->contract->tenant->user->name }}</small></td>
            <td>{{ $renewal->previous_end_date->format('d/m/Y') }}</td><td>{{ $renewal->requested_end_date->format('d/m/Y') }}</td>
            <td><x-rental-status :status="$renewal->status" :labels="\App\Models\ContractRenewal::STATUSES" /></td>
        </tr>@empty<tr><td colspan="5" class="text-center text-muted py-5">Chưa có yêu cầu gia hạn.</td></tr>@endforelse</tbody>
    </table></div></div>
    {{ $renewals->links() }}
</x-app-layout>
