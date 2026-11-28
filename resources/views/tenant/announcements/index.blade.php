<x-app-layout>
    <x-slot name="header">Thông báo từ quản lý</x-slot>
    @include('tenant.announcements.list')
    {{ $announcements->links() }}
</x-app-layout>
