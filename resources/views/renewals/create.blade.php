<x-app-layout>
    <x-slot name="header">Yêu cầu gia hạn · Hợp đồng #{{ $contract->id }}</x-slot>
    @include('admin.operations.errors')
    <div class="card"><div class="card-body">
        <p>Phòng <strong>{{ $contract->room->name }}</strong> · Hết hạn {{ $contract->end_date->format('d/m/Y') }} · Giá hiện tại {{ number_format($contract->current_monthly_price, 0, ',', '.') }} đ/tháng.</p>
        <p class="text-muted">Quản lý sẽ gửi thời hạn và giá đề xuất. Hợp đồng được gia hạn sau khi bạn xác nhận các điều khoản đó.</p>
        <form method="POST" action="{{ route('tenant.renewals.store', $contract) }}" data-submit-state>
            @csrf
            <div class="mb-3"><label for="requested_end_date" class="form-label">Muốn gia hạn đến ngày *</label><input id="requested_end_date" name="requested_end_date" type="date" min="{{ $contract->end_date->copy()->addDay()->toDateString() }}" max="{{ $contract->end_date->copy()->addYears(5)->toDateString() }}" value="{{ old('requested_end_date', $contract->end_date->copy()->addMonthsNoOverflow(6)->toDateString()) }}" class="form-control" required></div>
            <div class="mb-4"><label for="tenant_note" class="form-label">Lời nhắn cho quản lý</label><textarea id="tenant_note" name="tenant_note" rows="3" maxlength="2000" class="form-control">{{ old('tenant_note') }}</textarea></div>
            <button class="btn btn-primary"><span data-submit-label>Gửi yêu cầu gia hạn</span></button>
            <a href="{{ route('tenant.contracts.show', $contract) }}" class="btn btn-outline-secondary">Quay lại</a>
        </form>
    </div></div>
</x-app-layout>
