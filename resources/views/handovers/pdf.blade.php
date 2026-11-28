<!DOCTYPE html>
<html lang="vi"><head><meta charset="UTF-8"><title>Biên bản bàn giao #{{ $handover->id }}</title>
<style>
    @page { margin: 30px; } body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.55; color:#222; }
    h1 { text-align:center;font-size:18px;margin-bottom:4px; } h2 {font-size:12px;margin-top:20px;}
    .center{text-align:center}.muted{color:#666} table{width:100%;border-collapse:collapse;table-layout:fixed}
    th,td{border:1px solid #ccc;padding:7px;vertical-align:top;word-wrap:break-word} th{background:#f3f3f3}
    .sign td{width:50%;height:65px} .photo{page-break-inside:avoid;margin:12px 0}
    .photo img{max-width:100%;max-height:420px} .note{white-space:pre-wrap;word-wrap:break-word}
    .page-footer{position:fixed;bottom:-18px;right:0;color:#666;font-size:8px}
    .page-number:before{content:counter(page)}
</style></head><body>
@php($s = $handover->snapshot)
<div class="page-footer">Biên bản #{{ $handover->id }} · Trang <span class="page-number"></span></div>
<h1>BIÊN BẢN BÀN GIAO {{ $handover->kind === 'checkin' ? 'NHẬN PHÒNG' : 'TRẢ PHÒNG' }}</h1>
<p class="center">Số {{ $handover->id }} · Hợp đồng #{{ $handover->contract_id }} · {{ $handover->handover_on->format('d/m/Y') }}</p>
<p class="center"><strong>{{ \App\Models\RoomHandover::STATUSES[$handover->status] }}</strong>@if($handover->status !== 'completed')<br><span class="muted">Biên bản chưa hoàn tất xác nhận của hai bên.</span>@endif</p>
<p><strong>Phòng:</strong> {{ $s['room'] }} · {{ $s['house'] }}<br><strong>Địa chỉ:</strong> {{ $s['address'] }}<br><strong>Người thuê:</strong> {{ $s['tenant'] }}<br><strong>Người ở cùng được ghi tên:</strong> {{ collect($s['residents'])->pluck('name')->join(', ') ?: 'Không có' }}</p>
<p><strong>Chỉ số điện:</strong> {{ number_format($handover->electricity_value,2,',','.') }} kWh · <strong>Chỉ số nước:</strong> {{ number_format($handover->water_value,2,',','.') }} m³</p>
<h2>1. Kiểm kê thiết bị</h2>
<table><thead><tr><th style="width:26%">Thiết bị</th><th style="width:22%">Theo danh mục</th><th style="width:22%">Kiểm kê thực tế</th><th>Ghi chú</th></tr></thead><tbody>
@forelse($s['items'] as $item)<tr><td>{{ $item['name'] }}<br>{{ $item['asset_code'] }}</td><td>{{ $item['quantity'] }} cái<br>{{ \App\Models\RoomEquipment::CONDITIONS[$item['condition']] }}</td><td>{{ $item['observed_quantity'] }} cái<br>{{ \App\Models\RoomEquipment::CONDITIONS[$item['observed_condition']] }}</td><td>{{ $item['inspection_note'] ?: '—' }}</td></tr>
@empty<tr><td colspan="4">Không có thiết bị được ghi nhận.</td></tr>@endforelse
</tbody></table>
<h2>2. Hiện trạng / Thỏa thuận bàn giao</h2><p class="note">{{ $handover->notes ?: 'Không có ghi chú thêm.' }}</p>
@if($handover->tenant_response)<p class="note"><strong>Phản hồi người thuê:</strong> {{ $handover->tenant_response }}</p>@endif
@if($handover->cancellation_reason)<p class="note"><strong>Lý do huỷ:</strong> {{ $handover->cancellation_reason }}</p>@endif
<h2>3. Xác nhận trên hệ thống</h2>
<table class="sign"><tr><td><strong>Phía quản lý</strong><br>{{ $handover->admin_confirmed_at ? ($s['admin_confirmed_name'] ?? $handover->adminConfirmer?->name) : 'Chưa xác nhận' }}<br>{{ $handover->admin_confirmed_at?->format('d/m/Y H:i') }}</td><td><strong>Phía người thuê</strong><br>{{ $handover->tenant_confirmed_at ? $s['tenant'] : 'Chưa xác nhận' }}<br>{{ $handover->tenant_confirmed_at?->format('d/m/Y H:i') }}</td></tr></table>
<p class="muted">Nội dung kiểm kê và ảnh được lưu tại thời điểm lập biên bản. @if($handover->supersedes_id)Thay thế biên bản #{{ $handover->supersedes_id }}.@endif</p>
@if($photos->count())@foreach($photos as $photo)<div class="photo">@if($loop->first)<h2>4. Ảnh hiện trạng</h2>@endif<p>{{ $loop->iteration }}. {{ $photo['name'] }}</p><img src="{{ $photo['data'] }}" alt="Ảnh hiện trạng"></div>@endforeach @endif
</body></html>
