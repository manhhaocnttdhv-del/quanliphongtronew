<x-app-layout>
    <x-slot name="header">{{ $handover->exists ? 'Sửa bản nháp bàn giao' : 'Lập biên bản '.mb_strtolower(\App\Models\RoomHandover::KINDS[$handover->kind]) }}</x-slot>
    @include('admin.operations.errors')
    @php
        $handoverDateMin = $contract->start_date->toDateString();
        $handoverDateMax = $handover->kind === 'checkin' ? $contract->end_date->toDateString() : today()->toDateString();
        $handoverDateUnavailable = $handoverDateMin > $handoverDateMax;
    @endphp
    <div class="card"><div class="card-body">
        <p><strong>{{ $contract->room->house->name }} / {{ $contract->room->name }}</strong> · {{ $contract->tenant->user->name }} · Hợp đồng #{{ $contract->id }}</p>
        <p class="text-muted">Kiểm kê thực tế rồi lưu bản nháp. Sau khi quản lý xác nhận gửi, nội dung và ảnh sẽ được giữ nguyên để người thuê kiểm tra.</p>
        @if($handoverDateUnavailable)
            <p class="alert alert-warning" role="status">Hợp đồng bắt đầu ngày {{ $contract->start_date->format('d/m/Y') }}. Chưa thể lập biên bản trả phòng trước ngày bắt đầu thuê.</p>
        @endif
        <form method="POST" enctype="multipart/form-data" action="{{ $handover->exists ? route('admin.handovers.update', $handover) : route('admin.handovers.store', $contract) }}" data-submit-state>
            @csrf @if($handover->exists) @method('PUT')<input type="hidden" name="revision" value="{{ $handover->revision }}">@endif
            <input type="hidden" name="kind" value="{{ $handover->kind }}">
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label for="handover_on" class="form-label">Ngày {{ mb_strtolower(\App\Models\RoomHandover::KINDS[$handover->kind]) }} *</label>
                    <input id="handover_on" name="handover_on" type="date" min="{{ $handoverDateMin }}" max="{{ $handoverDateMax }}" value="{{ old('handover_on', $handover->handover_on?->toDateString()) }}" class="form-control @error('handover_on') is-invalid @enderror" aria-describedby="handover-date-help" @disabled($handoverDateUnavailable) required>
                    @error('handover_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <small id="handover-date-help" class="d-block text-muted mt-2">
                        @if($handover->kind === 'checkin')
                            Chọn từ {{ $contract->start_date->format('d/m/Y') }} đến {{ $contract->end_date->format('d/m/Y') }}. Có thể lập nháp và xác nhận gửi trước ngày nhận phòng dự kiến. Thời điểm xác nhận được lưu riêng.
                        @elseif(!$handoverDateUnavailable)
                            Chọn từ {{ $contract->start_date->format('d/m/Y') }} đến {{ today()->format('d/m/Y') }}. Ngày trả phòng phải là ngày đã đến.
                        @endif
                    </small>
                </div>
                @foreach(['electricity_value'=>'Chỉ số điện (kWh)','water_value'=>'Chỉ số nước (m³)'] as $key=>$label)
                <div class="col-md-4"><label for="{{ $key }}" class="form-label">{{ $label }} *</label><input id="{{ $key }}" name="{{ $key }}" type="number" min="0" max="9999999" step="0.01" value="{{ old($key, $handover->$key) }}" class="form-control" required></div>
                @endforeach
            </div>
            <h2 class="h5 mb-3">Kiểm kê thiết bị</h2>
            <p class="small text-muted d-lg-none">Vuốt ngang bảng để nhập tình trạng và ghi chú của từng thiết bị.</p>
            @php($previous = collect($handover->snapshot['items'] ?? [])->keyBy('id'))
            <div class="table-responsive position-relative mb-4"><table class="table align-middle">
                <thead><tr><th>Thiết bị / Theo danh mục</th><th style="min-width:110px">Số lượng thực tế</th><th style="min-width:170px">Tình trạng thực tế</th><th style="min-width:200px">Ghi chú kiểm kê</th></tr></thead>
                <tbody>@forelse($inventory as $i=>$item)<tr>
                    <td><strong>{{ $item['name'] }}</strong><small class="d-block text-muted">{{ $item['asset_code'] }} · {{ $item['quantity'] }} cái · {{ \App\Models\RoomEquipment::CONDITIONS[$item['condition']] }}</small><input type="hidden" name="items[{{ $i }}][equipment_id]" value="{{ $item['id'] }}"></td>
                    <td><label class="visually-hidden" for="qty-{{ $i }}">Số lượng {{ $item['name'] }}</label><input id="qty-{{ $i }}" name="items[{{ $i }}][quantity]" type="number" min="0" max="9999" value="{{ old('items.'.$i.'.quantity', $previous->get($item['id'])['observed_quantity'] ?? $item['quantity']) }}" class="form-control" required></td>
                    <td><label class="visually-hidden" for="condition-{{ $i }}">Tình trạng {{ $item['name'] }}</label><select id="condition-{{ $i }}" name="items[{{ $i }}][condition]" class="form-select" required>@foreach(\App\Models\RoomEquipment::CONDITIONS as $key=>$label)<option value="{{ $key }}" @selected(old('items.'.$i.'.condition', $previous->get($item['id'])['observed_condition'] ?? $item['condition']) === $key)>{{ $label }}</option>@endforeach</select></td>
                    <td><label class="visually-hidden" for="note-{{ $i }}">Ghi chú {{ $item['name'] }}</label><textarea id="note-{{ $i }}" name="items[{{ $i }}][note]" rows="2" maxlength="1000" class="form-control">{{ old('items.'.$i.'.note', $previous->get($item['id'])['inspection_note'] ?? '') }}</textarea></td>
                </tr>@empty<tr><td colspan="4" class="text-muted">Phòng chưa có thiết bị trong danh mục. <a href="{{ route('admin.equipment.create', ['room_id'=>$contract->room_id]) }}">Thêm thiết bị trước khi kiểm kê</a>.</td></tr>@endforelse</tbody>
            </table></div>
            <div class="mb-3"><label for="photos" class="form-label">Ảnh hiện trạng nhận/trả phòng</label><input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple class="form-control"><small class="text-muted">Tối đa 10 ảnh/biên bản, mỗi ảnh 5 MB. Có thể chụp ảnh trực tiếp bằng điện thoại hoặc chọn ảnh có sẵn.</small></div>
            @if($handover->exists && $handover->photos->count())<div class="row g-2 mb-3">@foreach($handover->photos as $photo)<div class="col-6 col-md-3"><a href="{{ route('handovers.photo', [$handover,$photo]) }}" target="_blank" rel="noopener"><img src="{{ route('handovers.photo', [$handover,$photo]) }}" alt="{{ $photo->original_name }}" class="img-fluid rounded" style="height:140px;width:100%;object-fit:cover"></a></div>@endforeach</div><p class="small text-muted">Đã đính kèm {{ $handover->photos->count() }}/10 ảnh.</p>@endif
            <div class="mb-4"><label for="notes" class="form-label">Hiện trạng phòng / Chìa khóa / Thỏa thuận bàn giao</label><textarea id="notes" name="notes" rows="4" maxlength="5000" class="form-control">{{ old('notes', $handover->notes) }}</textarea></div>
            <div class="d-flex gap-2"><button class="btn btn-primary" @disabled($handoverDateUnavailable)><span data-submit-label>Lưu bản nháp kiểm kê</span></button><a href="{{ route('admin.contracts.show', $contract) }}" class="btn btn-outline-secondary">Quay lại hợp đồng</a></div>
        </form>
    </div></div>
</x-app-layout>
