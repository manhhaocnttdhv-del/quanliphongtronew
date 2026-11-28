<x-app-layout>
    <x-slot name="header">{{ $equipment->name }} · {{ $equipment->asset_code }}</x-slot>
    @php($prefix = $isAdmin ? 'admin' : 'tenant')
    <div class="d-flex gap-2 flex-wrap mb-4">
        <a href="{{ route($prefix.'.equipment.index', ['room_id' => $equipment->room_id]) }}" class="btn btn-outline-secondary">Thiết bị cùng phòng</a>
        @if($isAdmin)<a href="{{ route('admin.equipment.edit', $equipment) }}" class="btn btn-primary">Cập nhật thiết bị</a>
        @else<a href="{{ route('tenant.maintenance-tickets.create', ['equipment_id' => $equipment->id, 'contract_id' => $contractId]) }}" class="btn btn-primary">Báo hỏng thiết bị</a>@endif
    </div>
    <div class="card"><div class="card-body"><dl class="row mb-0">
        <dt class="col-sm-3">Phòng</dt><dd class="col-sm-9">{{ $equipment->room->house->name }} / {{ $equipment->room->name }}</dd>
        <dt class="col-sm-3">Số lượng / tình trạng</dt><dd class="col-sm-9">{{ $equipment->quantity }} · <x-rental-status :status="$equipment->condition" :labels="\App\Models\RoomEquipment::CONDITIONS" /></dd>
        <dt class="col-sm-3">Số sê-ri</dt><dd class="col-sm-9">{{ $equipment->serial_number ?? 'Chưa ghi nhận' }}</dd>
        <dt class="col-sm-3">Ngày mua</dt><dd class="col-sm-9">{{ $equipment->purchased_on?->format('d/m/Y') ?? 'Chưa ghi nhận' }}</dd>
        <dt class="col-sm-3">Bảo hành đến</dt><dd class="col-sm-9">{{ $equipment->warranty_until?->format('d/m/Y') ?? 'Chưa ghi nhận' }}</dd>
        <dt class="col-sm-3">Ghi chú</dt><dd class="col-sm-9 text-break" style="white-space:pre-line">{{ $equipment->notes ?: '—' }}</dd>
    </dl></div></div>
    <div class="card"><div class="card-header"><h2 class="card-title">Báo cáo sự cố & sửa chữa</h2></div><div class="card-body">
        @forelse($tickets as $ticket)<article class="border-bottom pb-3 mb-3">
            <a class="fw-bold" href="{{ route($prefix.'.maintenance-tickets.show', $ticket) }}">#{{ $ticket->id }} · {{ $ticket->title }}</a>
            <p class="text-muted small">{{ $ticket->created_at->format('d/m/Y H:i') }} · {{ ['pending'=>'Chờ xử lý','in_progress'=>'Đang sửa','done'=>'Đã xong','cancelled'=>'Đã huỷ'][$ticket->status] ?? $ticket->status }}</p>
            <p class="text-break">{{ $ticket->description }}</p>
            @if($ticket->admin_response)<p class="mb-0"><strong>Phản hồi:</strong> {{ $ticket->admin_response }}</p>@endif
        </article>@empty<p class="text-muted mb-0">Chưa có báo cáo sự cố{{ $isAdmin ? '' : ' của bạn' }} cho thiết bị này.</p>@endforelse
    </div></div>
    @if($isAdmin)<div class="card"><div class="card-header"><h2 class="card-title">Lịch sử thiết bị</h2></div><div class="card-body">
        @foreach($events as $event)<article class="border-bottom pb-3 mb-3">
            <strong>{{ ['created'=>'Thêm thiết bị','updated'=>'Cập nhật thiết bị','reported'=>'Ghi nhận sự cố','repair_update'=>'Cập nhật sửa chữa'][$event->action] ?? $event->action }}</strong>
            <small class="d-block text-muted">{{ $event->created_at->format('d/m/Y H:i') }} · {{ $event->actor?->name ?? 'Hệ thống' }}</small>
            @if($event->maintenance_ticket_id)<a href="{{ route('admin.maintenance-tickets.show', $event->maintenance_ticket_id) }}">Sự cố #{{ $event->maintenance_ticket_id }}</a>@endif
            @if(in_array($event->action, ['created','updated']))
            <ul class="mt-2 mb-0">@foreach(['name'=>'Tên','quantity'=>'Số lượng','condition'=>'Tình trạng','serial_number'=>'Sê-ri','purchased_on'=>'Ngày mua','warranty_until'=>'Bảo hành đến','notes'=>'Ghi chú'] as $key=>$label)
                @if(($event->before[$key] ?? null) !== ($event->after[$key] ?? null))
                <li class="text-break">{{ $label }}: {{ $key === 'condition' ? (\App\Models\RoomEquipment::CONDITIONS[$event->before[$key] ?? ''] ?? '—') : ($event->before[$key] ?? '—') }} → {{ $key === 'condition' ? (\App\Models\RoomEquipment::CONDITIONS[$event->after[$key] ?? ''] ?? '—') : ($event->after[$key] ?? '—') }}</li>
                @endif
            @endforeach</ul>
            @elseif($event->note)<p class="mb-0 text-break">{{ $event->note }}</p>@endif
        </article>@endforeach
    </div></div>@endif
</x-app-layout>
