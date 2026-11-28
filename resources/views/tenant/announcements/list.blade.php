<div class="card card-round mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0"><i class="fas fa-bullhorn text-warning me-2" aria-hidden="true"></i>Bảng Tin & Thông Báo</h2>
        @unless(request()->routeIs('tenant.announcements.index'))
        <a href="{{ route('tenant.announcements.index') }}" class="btn btn-sm btn-outline-primary">Xem tất cả</a>
        @endunless
    </div>
    <div class="card-body">
        @forelse($announcements as $announcement)
        <article class="border-bottom pb-3 mb-3 text-break">
            <h3 class="h6 fw-bold mb-1">
                <a href="{{ route('tenant.announcements.show', $announcement) }}">{{ $announcement->title }}</a>
                @if($announcement->is_pinned)<span class="badge bg-warning text-dark ms-1">Ghim</span>@endif
            </h3>
            <p class="small text-muted mb-2">{{ $announcement->house?->name ?? 'Toàn hệ thống' }} · {{ $announcement->published_at->format('H:i d/m/Y') }}</p>
            <p class="mb-0" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($announcement->content, 240) }}</p>
        </article>
        @empty
        <p class="text-muted mb-0">Không có thông báo mới nào từ ban quản lý.</p>
        @endforelse
    </div>
</div>
