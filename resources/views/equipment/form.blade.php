<x-app-layout>
    <x-slot name="header">{{ $equipment->exists ? 'Cập nhật thiết bị' : 'Thêm thiết bị vào phòng' }}</x-slot>
    @include('admin.operations.errors')
    <div class="card"><div class="card-body">
    <form method="POST" action="{{ $equipment->exists ? route('admin.equipment.update', $equipment) : route('admin.equipment.store') }}" data-submit-state>
        @csrf @if($equipment->exists) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-md-6"><label for="room_id" class="form-label">Phòng *</label>
                @if($equipment->exists)<p class="form-control-plaintext">{{ $equipment->room->house->name }} / {{ $equipment->room->name }}</p>
                @else<select id="room_id" name="room_id" class="form-select" required><option value="">Chọn phòng</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected(old('room_id', $equipment->room_id) == $room->id)>{{ $room->house->name }} / {{ $room->name }}</option>@endforeach</select>@endif
            </div>
            <div class="col-md-6"><label for="asset_code" class="form-label">Mã thiết bị *</label><input id="asset_code" name="asset_code" value="{{ old('asset_code', $equipment->asset_code) }}" class="form-control" pattern="[A-Za-z0-9_-]+" maxlength="60" required><small class="text-muted">Mã duy nhất, gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.</small></div>
            <div class="col-md-6"><label for="name" class="form-label">Tên thiết bị *</label><input id="name" name="name" value="{{ old('name', $equipment->name) }}" class="form-control" maxlength="150" required></div>
            <div class="col-md-3"><label for="quantity" class="form-label">Số lượng *</label><input id="quantity" name="quantity" type="number" min="1" max="9999" value="{{ old('quantity', $equipment->quantity) }}" class="form-control" required></div>
            <div class="col-md-3"><label for="condition" class="form-label">Tình trạng *</label><select id="condition" name="condition" class="form-select" required>@foreach(\App\Models\RoomEquipment::CONDITIONS as $value => $label)<option value="{{ $value }}" @selected(old('condition', $equipment->condition) === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-4"><label for="serial_number" class="form-label">Số sê-ri</label><input id="serial_number" name="serial_number" value="{{ old('serial_number', $equipment->serial_number) }}" maxlength="100" class="form-control"></div>
            <div class="col-md-4"><label for="purchased_on" class="form-label">Ngày mua</label><input id="purchased_on" name="purchased_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('purchased_on', $equipment->purchased_on?->toDateString()) }}" class="form-control"></div>
            <div class="col-md-4"><label for="warranty_until" class="form-label">Bảo hành đến</label><input id="warranty_until" name="warranty_until" type="date" value="{{ old('warranty_until', $equipment->warranty_until?->toDateString()) }}" class="form-control"></div>
            <div class="col-12"><label for="notes" class="form-label">Ghi chú / Nội dung sửa chữa</label><textarea id="notes" name="notes" rows="3" maxlength="3000" class="form-control">{{ old('notes', $equipment->notes) }}</textarea><small class="text-muted">Lịch sử thay đổi được lưu. Chọn “Ngừng sử dụng” khi thiết bị đã loại bỏ.</small></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button class="btn btn-primary"><span data-submit-label>Lưu thiết bị</span></button><a class="btn btn-outline-secondary" href="{{ route('admin.equipment.index') }}">Quay lại</a></div>
    </form>
    </div></div>
</x-app-layout>
