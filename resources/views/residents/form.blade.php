<x-app-layout>
    <x-slot name="header">{{ $resident->exists ? 'Cập nhật người ở cùng' : 'Thêm người ở cùng' }}</x-slot>
    @php($prefix = auth()->user()->hasRole('admin') ? 'admin' : 'tenant')
    @include('admin.operations.errors')
    <div class="card"><div class="card-body">
        <p class="text-muted">Hợp đồng #{{ $contract->id }} · {{ $contract->room->name }} · Người đứng tên: {{ $contract->tenant->user->name }}</p>
        <form method="POST" action="{{ $resident->exists ? route($prefix.'.residents.update', [$contract, $resident]) : route($prefix.'.residents.store', $contract) }}" data-submit-state>
            @csrf @if($resident->exists) @method('PUT') @endif
            <div class="row g-3">
                <div class="col-md-6"><label for="full_name" class="form-label">Họ tên *</label><input id="full_name" name="full_name" value="{{ old('full_name', $resident->full_name) }}" maxlength="150" class="form-control" required></div>
                <div class="col-md-6"><label for="phone" class="form-label">Điện thoại liên hệ</label><input id="phone" name="phone" type="tel" value="{{ old('phone', $resident->phone) }}" maxlength="25" class="form-control"></div>
                <div class="col-md-6"><label for="birthday" class="form-label">Ngày sinh</label><input id="birthday" name="birthday" type="date" max="{{ today()->toDateString() }}" value="{{ old('birthday', $resident->birthday?->toDateString()) }}" class="form-control"></div>
                <div class="col-md-6"><label for="relationship" class="form-label">Quan hệ với người đứng tên</label><input id="relationship" name="relationship" value="{{ old('relationship', $resident->relationship) }}" maxlength="100" placeholder="Bạn cùng phòng, người thân…" class="form-control"></div>
                <div class="col-md-6"><label for="moved_in_on" class="form-label">Ngày vào *</label><input id="moved_in_on" name="moved_in_on" type="date" min="{{ $contract->start_date->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('moved_in_on', $resident->moved_in_on?->toDateString()) }}" class="form-control" required></div>
                <div class="col-md-6"><label for="moved_out_on" class="form-label">Ngày ra</label><input id="moved_out_on" name="moved_out_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('moved_out_on', $resident->moved_out_on?->toDateString()) }}" class="form-control"><small class="text-muted">Để trống nếu vẫn đang ở.</small></div>
                <div class="col-12"><label for="notes" class="form-label">Ghi chú</label><textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-control">{{ old('notes', $resident->notes) }}</textarea></div>
            </div>
            <div class="d-flex gap-2 mt-4"><button class="btn btn-primary"><span data-submit-label>Lưu thông tin</span></button><a href="{{ route($prefix.'.residents.index', $contract) }}" class="btn btn-outline-secondary">Quay lại</a></div>
        </form>
    </div></div>
</x-app-layout>
