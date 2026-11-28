<x-app-layout>
    <x-slot name="header">Chi tiết thông báo</x-slot>
    <article class="card card-round">
        <div class="card-body text-break">
            <h1 class="h4">{{ $announcement->title }}</h1>
            <p class="text-muted small">{{ $announcement->house?->name ?? 'Toàn hệ thống' }} · {{ $announcement->published_at->format('H:i d/m/Y') }}</p>
            <div style="white-space:pre-line">{{ $announcement->content }}</div>
            <a href="{{ route('tenant.announcements.index') }}" class="btn btn-outline-primary mt-4">Quay lại thông báo</a>
        </div>
    </article>
</x-app-layout>
