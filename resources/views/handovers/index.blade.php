<x-app-layout>
    <x-slot name="header">Bàn giao phòng</x-slot>
    @php($prefix = auth()->user()->hasRole('admin') ? 'admin' : 'tenant')
    @include('admin.operations.errors')
    <p class="text-muted">Biên bản nhận/trả phòng gồm kiểm kê, chỉ số điện nước, ảnh hiện trạng và xác nhận của hai bên.</p>
    <form method="GET" class="d-flex gap-2 flex-wrap mb-4 align-items-end">
        @if(request('contract_id'))<input type="hidden" name="contract_id" value="{{ request('contract_id') }}">@endif
        <div><label for="kind" class="form-label">Loại biên bản</label><select id="kind" name="kind" class="form-select"><option value="">Tất cả</option>@foreach(\App\Models\RoomHandover::KINDS as $key=>$label)<option value="{{ $key }}" @selected(request('kind') === $key)>{{ $label }}</option>@endforeach</select></div>
        <button class="btn btn-outline-primary">Lọc biên bản</button>
        <a class="btn btn-outline-secondary" href="{{ route($prefix.'.contracts.index') }}">Danh sách hợp đồng</a>
    </form>
    @if($prefix === 'admin')<p class="small text-muted">Mở chi tiết hợp đồng để lập biên bản nhận hoặc trả phòng.</p>@endif
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Biên bản</th><th>Phòng / Người thuê</th><th>Ngày bàn giao</th><th>Trạng thái</th></tr></thead>
        <tbody>@forelse($handovers as $handover)<tr>
            <td><a class="fw-bold" href="{{ route($prefix.'.handovers.show', $handover) }}">#{{ $handover->id }} · {{ \App\Models\RoomHandover::KINDS[$handover->kind] }}</a><small class="d-block text-muted">Hợp đồng #{{ $handover->contract_id }}</small></td>
            <td>{{ $handover->snapshot['room'] }} · {{ $handover->snapshot['house'] }}<small class="d-block text-muted">{{ $handover->snapshot['tenant'] }}</small></td>
            <td>{{ $handover->handover_on->format('d/m/Y') }}</td><td><x-rental-status :status="$handover->status" :labels="\App\Models\RoomHandover::STATUSES" /></td>
        </tr>@empty<tr><td colspan="4" class="text-center text-muted py-5">Chưa có biên bản bàn giao.</td></tr>@endforelse</tbody>
    </table></div></div>
    {{ $handovers->links() }}
</x-app-layout>
