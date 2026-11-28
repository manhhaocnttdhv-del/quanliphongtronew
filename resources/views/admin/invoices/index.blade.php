<x-app-layout>
    <x-slot name="header">Hóa Đơn & Thu Tiền</x-slot>

    <div class="card card-round">
        <div class="card-header">
            <div class="card-head-row flex-wrap gap-2">
                <div class="card-title">Danh sách Hóa đơn</div>
                <div class="card-tools d-flex align-items-center flex-wrap gap-2">
                    <a href="{{ route('admin.billing.index') }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-calculator me-1" aria-hidden="true"></i> Lập hàng loạt</a>
                    <a href="{{ route('admin.invoices.create') }}" class="btn btn-primary btn-round btn-sm">
                        <i class="fas fa-plus me-1"></i> Lập Hóa Đơn
                    </a>
                    <form action="{{ route('admin.invoices.index') }}" method="GET" class="admin-filter-form ops-list-filter">
                        <select name="month" aria-label="Lọc tháng hóa đơn" class="form-select form-select-sm" style="width:130px" onchange="this.form.submit()">
                            <option value="">-- Tất cả tháng</option>
                            @for($i=1;$i<=12;$i++)
                                <option value="{{ $i }}" {{ request('month')==$i?'selected':'' }}>Tháng {{ $i }}</option>
                            @endfor
                        </select>
                        <select name="year" aria-label="Lọc năm hóa đơn" class="form-select form-select-sm" style="width:120px" onchange="this.form.submit()">
                            <option value="">Tất cả năm</option>
                            @for($year = now()->year + 1; $year >= now()->year - 5; $year--)
                            <option value="{{ $year }}" @selected(request('year') == $year)>Năm {{ $year }}</option>
                            @endfor
                        </select>
                        <select name="status" aria-label="Lọc trạng thái hóa đơn" class="form-select form-select-sm" style="width:155px" onchange="this.form.submit()">
                            <option value="">-- Tất cả trạng thái</option>
                            <option value="unpaid"   {{ request('status')=='unpaid'  ?'selected':'' }}>Chưa thanh toán</option>
                            <option value="partial"  {{ request('status')=='partial' ?'selected':'' }}>Đóng 1 phần</option>
                            <option value="paid"     {{ request('status')=='paid'    ?'selected':'' }}>Đã hoàn tất</option>
                            <option value="overdue"  {{ request('status')=='overdue' ?'selected':'' }}>Quá hạn</option>
                        </select>
                        @if(request()->hasAny(['month','year','status']))
                            <a href="{{ route('admin.invoices.index') }}" class="btn btn-sm btn-light">Bỏ lọc</a>
                        @endif
                    </form>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-items-center mb-0 ops-responsive-table">
                    <thead class="thead-light">
                        <tr>
                            <th>Mã HĐ</th>
                            <th>Khách & Phòng</th>
                            <th class="text-end">Tổng cộng</th>
                            <th class="text-end">Đã thu / Còn nợ</th>
                            <th class="text-center">Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoices as $invoice)
                        <tr>
                            <td class="fw-bold text-muted ops-record-primary" style="font-size:.8rem">
                                INV{{ $invoice->year }}{{ str_pad($invoice->month,2,'0',STR_PAD_LEFT) }}-{{ sprintf('%03d',$invoice->id) }}
                            </td>
                            <td data-label="Khách / Phòng">
                                <div class="fw-semibold">{{ $invoice->contract->tenant->user->name ?? 'N/A' }}</div>
                                <small class="text-muted">Phòng {{ $invoice->contract->room->name ?? 'N/A' }}</small>
                            </td>
                            <td class="text-end fw-bold text-primary" data-label="Tổng cộng">{{ number_format($invoice->total,0,',','.') }}đ</td>
                            <td class="text-end" data-label="Đã thu / Còn nợ">
                                <span class="text-success">{{ number_format($invoice->paid_amount,0,',','.') }}đ</span><br>
                                @if($invoice->debt > 0)
                                    <span class="badge badge-danger">Nợ: {{ number_format($invoice->debt,0,',','.') }}đ</span>
                                @endif
                            </td>
                            <td class="text-center" data-label="Trạng thái">
                                @if($invoice->status=='unpaid')     <span class="badge badge-secondary">Chưa thu</span>
                                @elseif($invoice->status=='partial') <span class="badge badge-warning">Thu thiếu</span>
                                @elseif($invoice->status=='paid')    <span class="badge badge-success">Hoàn tất</span>
                                @elseif($invoice->status=='overdue') <span class="badge badge-danger">Quá hạn</span>
                                @endif
                            </td>
                            <td class="text-end ops-record-controls">
                                <div class="ops-record-actions">
                                    <a href="{{ route('admin.invoices.show', $invoice) }}" class="btn btn-sm btn-secondary btn-round" aria-label="Xem hóa đơn {{ $invoice->id }}" title="Xem hóa đơn"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                    <a href="{{ route('admin.invoices.edit', $invoice) }}" class="btn btn-sm btn-info btn-round" aria-label="Cập nhật hóa đơn {{ $invoice->id }}" title="Cập nhật hóa đơn"><i class="fas fa-money-bill-wave" aria-hidden="true"></i></a>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Không tìm thấy hóa đơn nào.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($invoices->hasPages())
        <div class="card-footer">{{ $invoices->links() }}</div>
        @endif
    </div>
</x-app-layout>
