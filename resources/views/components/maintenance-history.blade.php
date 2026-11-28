@props(['ticket'])
<section class="card card-round mt-3" aria-labelledby="maintenance-history-heading">
    <div class="card-body">
        <h2 id="maintenance-history-heading" class="h5 mb-3">Lịch sử xử lý</h2>
        @forelse($ticket->updates as $update)
        <div class="border-start ps-3 pb-3 text-break">
            <div class="fw-semibold">
                {{ $update->from_status ? (\App\Models\MaintenanceTicket::STATUS_LABELS[$update->from_status] . ' → ') : 'Tạo báo cáo → ' }}
                {{ \App\Models\MaintenanceTicket::STATUS_LABELS[$update->to_status] }}
            </div>
            <p class="small text-muted mb-1">{{ $update->actor?->name ?? 'Tài khoản đã xoá' }} · {{ $update->created_at->format('H:i d/m/Y') }}</p>
            @if($update->response)
            <p class="mb-0 small" style="white-space:pre-line">{{ $update->response }}</p>
            @endif
        </div>
        @empty
        <p class="text-muted mb-0">Chưa có cập nhật xử lý được ghi nhận.</p>
        @endforelse
    </div>
</section>
