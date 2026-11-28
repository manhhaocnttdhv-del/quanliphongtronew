<?php

namespace App\Notifications;

use App\Models\MaintenanceTicket;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class MaintenanceTicketUpdated extends Notification
{
    public function __construct(public MaintenanceTicket $ticket)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'maintenance_updated',
            'ticket_id' => $this->ticket->id,
            'icon' => 'fas fa-tools',
            'color' => 'text-info',
            'title' => 'Sự cố #'.$this->ticket->id.': '.MaintenanceTicket::STATUS_LABELS[$this->ticket->status],
            'message' => Str::limit($this->ticket->admin_response ?: $this->ticket->title, 160),
            'url' => route(($notifiable->hasRole('admin') ? 'admin' : 'tenant').'.maintenance-tickets.show', $this->ticket),
        ];
    }
}
