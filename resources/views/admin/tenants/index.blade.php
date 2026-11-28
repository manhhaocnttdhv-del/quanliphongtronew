<x-app-layout>
    <x-slot name="header">Khách Thuê</x-slot>

    <div class="card card-round">
        <div class="card-header">
            <div class="card-head-row">
                <div class="card-title">Danh sách Người thuê trọ</div>
                <div class="card-tools d-flex align-items-center gap-2 ops-list-tools">
                    <a href="{{ route('admin.tenants.create') }}" class="btn btn-primary btn-round btn-sm">
                        <i class="fas fa-plus me-1"></i> Thêm Khách Thuê
                    </a>
                    <form action="{{ route('admin.tenants.index') }}" method="GET" role="search" class="ops-list-filter">
                        <div class="input-group">
                            <input type="search" name="q" value="{{ request('q') }}" maxlength="100" class="form-control" aria-label="Tìm khách thuê" placeholder="Tên, email, SĐT, CCCD">
                            <button class="btn btn-secondary" type="submit" aria-label="Tìm khách thuê" title="Tìm khách thuê"><i class="fas fa-search" aria-hidden="true"></i></button>
                        </div>
                    </form>
                    @if(request()->filled('q'))<a href="{{ route('admin.tenants.index') }}" class="btn btn-sm btn-light">Bỏ lọc</a>@endif
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-items-center mb-0 ops-responsive-table">
                    <thead class="thead-light">
                        <tr>
                            <th>ID</th>
                            <th>Khách thuê</th>
                            <th>SĐT / CCCD</th>
                            <th class="text-center">Giới tính</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tenants as $tenant)
                        <tr>
                            <td class="fw-bold text-muted" data-label="Mã khách">#{{ $tenant->id }}</td>
                            <td class="ops-record-primary">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="avatar-sm bg-info rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width:38px;height:38px;flex-shrink:0">
                                        {{ mb_substr($tenant->user->name, 0, 1) }}
                                    </div>
                                    <div>
                                        <div class="fw-semibold">{{ $tenant->user->name }}</div>
                                        <small class="text-muted">{{ $tenant->user->email }}</small>
                                    </div>
                                </div>
                            </td>
                            <td data-label="SĐT / CCCD">
                                <div>{{ $tenant->phone ?? 'N/A' }}</div>
                                <small class="text-muted">CCCD: {{ $tenant->cccd ?? 'N/A' }}</small>
                            </td>
                            <td class="text-center" data-label="Giới tính">
                                @if($tenant->gender == 'male')
                                    <span class="badge badge-primary">Nam</span>
                                @elseif($tenant->gender == 'female')
                                    <span class="badge badge-danger">Nữ</span>
                                @else
                                    <span class="badge badge-secondary">Khác</span>
                                @endif
                            </td>
                            <td class="text-end ops-record-controls">
                                <div class="ops-record-actions">
                                    <a href="{{ route('admin.tenants.edit', $tenant) }}"
                                       class="btn btn-sm btn-info btn-round" aria-label="Sửa khách thuê {{ $tenant->user->name }}" title="Sửa khách thuê">
                                        <i class="fas fa-pen" aria-hidden="true"></i>
                                    </a>
                                    <form action="{{ route('admin.tenants.destroy', $tenant) }}" method="POST" class="d-inline"
                                          onsubmit="return confirm('Xóa khách thuê này? Tài khoản đăng nhập cũng bị xóa!')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger btn-round" aria-label="Xóa khách thuê {{ $tenant->user->name }}" title="Xóa khách thuê">
                                            <i class="fas fa-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fas fa-users fa-2x mb-2 d-block"></i>
                                {{ request()->filled('q') ? 'Không tìm thấy khách thuê phù hợp.' : 'Chưa có khách thuê nào.' }}
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($tenants->hasPages())
        <div class="card-footer">{{ $tenants->links() }}</div>
        @endif
    </div>

</x-app-layout>
