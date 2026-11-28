<x-app-layout>
    <x-slot name="header">Người ở cùng · Phòng {{ $contract->room->name }}</x-slot>
    @php
        $prefix = auth()->user()->hasRole('admin') ? 'admin' : 'tenant';
        $present = $residents->filter(fn($person) => $person->moved_in_on->lte(today()) && (!$person->moved_out_on || $person->moved_out_on->gt(today())))->count();
    @endphp
    @include('admin.operations.errors')
    <div class="d-flex gap-2 flex-wrap mb-4">
        <a href="{{ route($prefix.'.contracts.show', $contract) }}" class="btn btn-outline-secondary">Hợp đồng #{{ $contract->id }}</a>
        @if($contract->status === 'active')<a href="{{ route($prefix.'.residents.create', $contract) }}" class="btn btn-primary">Thêm người ở cùng</a>@endif
    </div>
    <div class="card"><div class="card-body">
        <p class="mb-2"><strong>Người đứng tên:</strong> {{ $contract->tenant->user->name }} · {{ $contract->tenant->phone ?: $contract->tenant->user->email }}</p>
        <p class="mb-0 text-muted">{{ $contract->room->house->name }} · Sức chứa {{ $contract->room->max_occupants }} người. Đã ghi tên {{ 1 + $present }} người (gồm người đứng tên), số đăng ký trên hợp đồng: {{ $contract->occupants }}.</p>
        @if($contract->occupants > 1 + $present && $contract->status === 'active')<p class="small mt-2 mb-0">Còn {{ $contract->occupants - 1 - $present }} người chưa ghi tên. Thêm thông tin để hoàn tất danh sách.</p>@endif
    </div></div>
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Họ tên / Liên hệ</th><th>Quan hệ</th><th>Ngày vào</th><th>Ngày ra</th><th></th></tr></thead>
        <tbody>@forelse($residents as $resident)<tr>
            <td><strong>{{ $resident->full_name }}</strong><span class="d-block text-muted">{{ $resident->phone ?: 'Chưa có số điện thoại' }}</span></td>
            <td>{{ $resident->relationship ?: '—' }}</td><td>{{ $resident->moved_in_on->format('d/m/Y') }}</td>
            <td>{{ $resident->moved_out_on?->format('d/m/Y') ?? ($contract->status === 'active' ? 'Đang ở' : 'Chưa ghi ngày ra') }}</td>
            <td>@if($contract->status === 'active')<a class="btn btn-sm btn-outline-secondary" href="{{ route($prefix.'.residents.edit', [$contract, $resident]) }}">Cập nhật / Ghi ngày ra</a>@endif</td>
        </tr>@empty<tr><td colspan="5" class="text-center text-muted py-5">Chưa có người ở cùng được ghi tên.</td></tr>@endforelse</tbody>
    </table></div></div>
    @foreach($residents as $resident)
    <details class="card"><summary class="card-header">{{ $resident->full_name }} · Thông tin & lịch sử thay đổi</summary><div class="card-body">
        <p>Ngày sinh: {{ $resident->birthday?->format('d/m/Y') ?? 'Chưa ghi nhận' }}</p>
        @if($resident->notes)<p class="text-break">{{ $resident->notes }}</p>@endif
        @foreach($resident->changes as $change)<div class="border-top pt-2 mt-2">
            <small class="text-muted">{{ $change->created_at->format('d/m/Y H:i') }} · {{ $change->actor?->name ?? 'Hệ thống' }}</small>
            <ul class="mb-0">@foreach(['full_name'=>'Họ tên','phone'=>'Điện thoại','birthday'=>'Ngày sinh','relationship'=>'Quan hệ','moved_in_on'=>'Ngày vào','moved_out_on'=>'Ngày ra','notes'=>'Ghi chú'] as $key => $label)
                @if(($change->before[$key] ?? null) !== ($change->after[$key] ?? null))<li class="text-break">{{ $label }}: {{ $change->before[$key] ?? '—' }} → {{ $change->after[$key] ?? '—' }}</li>@endif
            @endforeach</ul>
        </div>@endforeach
    </div></details>
    @endforeach
    <p class="small text-muted">Ngày ra là ngày kết thúc lưu trú; người đã ra vẫn được giữ trong lịch sử.</p>
</x-app-layout>
