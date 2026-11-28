<x-app-layout>
    <x-slot name="header">Hợp Đồng Thuê</x-slot>

    <div class="card card-round">
        <div class="card-header">
            <div class="card-head-row">
                <div class="card-title">Danh sách Hợp đồng</div>
                <div class="card-tools">
                    <a href="{{ route('admin.contracts.create') }}" class="btn btn-primary btn-round btn-sm">
                        <i class="fas fa-plus me-1"></i> Tạo Hợp đồng
                    </a>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-items-center mb-0 ops-responsive-table">
                    <thead class="thead-light">
                        <tr>
                            <th style="min-width: 100px;">Mã HĐ</th>
                            <th style="min-width: 250px;">Phòng / Chi nhánh</th>
                            <th style="min-width: 180px;">Khách thuê</th>
                            <th style="min-width: 150px;">Thời gian</th>
                            <th class="text-center" style="min-width: 120px;">Trạng thái</th>
                            <th class="text-end" style="min-width: 120px;">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($contracts as $contract)
                        <tr>
                            <td class="fw-bold text-primary ops-record-primary">HD-{{ sprintf('%04d', $contract->id) }}</td>
                            <td data-label="Phòng / Chi nhánh">
                                <div class="fw-semibold">Phòng {{ $contract->room->name ?? 'N/A' }}</div>
                                <small class="text-muted">{{ $contract->room->house->name ?? 'N/A' }}</small>
                            </td>
                            <td class="fw-semibold" data-label="Khách thuê">{{ $contract->tenant->user->name ?? 'N/A' }}</td>
                            <td data-label="Thời gian">
                                <small>Từ: <strong>{{ $contract->start_date->format('d/m/Y') }}</strong></small><br>
                                <small>Đến: <strong>{{ $contract->end_date->format('d/m/Y') }}</strong></small>
                            </td>
                            <td class="text-center" data-label="Trạng thái">
                                @if($contract->status == 'active')
                                    <span class="badge badge-success">Hiệu lực</span>
                                @elseif($contract->status == 'expired')
                                    <span class="badge badge-warning">Hết hạn</span>
                                @elseif($contract->status == 'draft')
                                    <span class="badge badge-warning">Chờ hoàn tất thủ tục</span>
                                @elseif($contract->status == 'cancelled')
                                    <span class="badge badge-secondary">Đã hủy</span>
                                @else
                                    <span class="badge badge-danger">Đã thanh lý</span>
                                @endif
                            </td>
                            <td class="text-end ops-record-controls">
                                <div class="ops-record-actions">
                                    <a href="{{ route('admin.contracts.show', $contract) }}" class="btn btn-sm btn-secondary btn-round" aria-label="Xem hợp đồng {{ $contract->id }}" title="Xem hợp đồng"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                    <a href="{{ route('admin.contracts.pdf', $contract) }}" target="_blank" rel="noopener" class="btn btn-sm btn-danger btn-round" aria-label="PDF hợp đồng {{ $contract->id }}" title="Mở PDF"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
                                    <a href="{{ route('admin.contracts.edit', $contract) }}" class="btn btn-sm btn-info btn-round" aria-label="Sửa hợp đồng {{ $contract->id }}" title="Sửa hợp đồng"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">Chưa có hợp đồng nào.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($contracts->hasPages())
        <div class="card-footer">{{ $contracts->links() }}</div>
        @endif
    </div>
</x-app-layout>
