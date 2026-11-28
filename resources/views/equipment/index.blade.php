<x-app-layout>
    <x-slot name="header">{{ $isAdmin ? 'Quản lý thiết bị' : 'Thiết bị phòng tôi' }}</x-slot>
    @include('admin.operations.errors')
    @php($prefix = $isAdmin ? 'admin' : 'tenant')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <p class="text-muted mb-0">Kiểm kê thiết bị, theo dõi bảo hành và lịch sử sửa chữa theo từng phòng.</p>
        @if($isAdmin)<a class="btn btn-primary" href="{{ route('admin.equipment.create', ['room_id' => request('room_id')]) }}"><i class="fas fa-plus me-1" aria-hidden="true"></i> Thêm thiết bị</a>@endif
    </div>
    <form method="GET" class="row g-3 mb-4 align-items-end">
        @if(request('room_id'))<input type="hidden" name="room_id" value="{{ request('room_id') }}">@endif
        <div class="col-md-4"><label for="q" class="form-label">Tên hoặc mã thiết bị</label><input id="q" name="q" value="{{ request('q') }}" maxlength="100" class="form-control" placeholder="Điều hòa, khóa cửa…"></div>
        @if($isAdmin)<div class="col-md-3"><label for="house_id" class="form-label">Chi nhánh</label><select id="house_id" name="house_id" class="form-select"><option value="">Tất cả</option>@foreach($houses as $house)<option value="{{ $house->id }}" @selected(request('house_id') == $house->id)>{{ $house->name }}</option>@endforeach</select></div>@endif
        <div class="col-md-3"><label for="condition" class="form-label">Tình trạng</label><select id="condition" name="condition" class="form-select"><option value="">Tất cả</option>@foreach(\App\Models\RoomEquipment::CONDITIONS as $value => $label)<option value="{{ $value }}" @selected(request('condition') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-outline-primary w-100">Lọc thiết bị</button></div>
    </form>
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Thiết bị</th><th>Phòng</th><th>Số lượng</th><th>Tình trạng</th><th>Bảo hành đến</th><th></th></tr></thead>
        <tbody>@forelse($equipment as $item)<tr>
            <td><a class="fw-bold" href="{{ route($prefix.'.equipment.show', $item) }}">{{ $item->name }}</a><small class="d-block text-muted">{{ $item->asset_code }}</small></td>
            <td>{{ $item->room->name }}<small class="d-block text-muted">{{ $item->room->house->name }}</small></td>
            <td>{{ $item->quantity }}</td><td><x-rental-status :status="$item->condition" :labels="\App\Models\RoomEquipment::CONDITIONS" /></td>
            <td>{{ $item->warranty_until?->format('d/m/Y') ?? 'Chưa ghi nhận' }}@if($item->warranty_until?->lt(today()))<small class="d-block text-muted">Đã hết bảo hành</small>@endif</td>
            <td><a class="btn btn-sm btn-outline-secondary" href="{{ route($prefix.'.equipment.show', $item) }}">Chi tiết</a></td>
        </tr>@empty<tr><td colspan="6" class="text-center text-muted py-5">Chưa có thiết bị phù hợp.</td></tr>@endforelse</tbody>
    </table></div></div>
    {{ $equipment->links() }}
</x-app-layout>
