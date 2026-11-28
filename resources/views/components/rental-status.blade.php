@props(['status', 'labels'])
@php
    $color = match($status) {
        'completed', 'approved', 'good' => 'success',
        'pending', 'offered', 'awaiting_tenant', 'worn', 'repairing' => 'warning',
        'disputed', 'broken', 'rejected' => 'danger',
        default => 'secondary',
    };
@endphp
<span class="badge badge-{{ $color }}">{{ $labels[$status] ?? $status }}</span>
