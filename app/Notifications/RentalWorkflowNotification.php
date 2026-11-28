<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class RentalWorkflowNotification extends Notification
{
    public function __construct(public string $title, public string $message, public string $adminUrl, public string $tenantUrl) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'rental_workflow', 'icon' => 'fas fa-file-contract', 'color' => 'text-info',
            'title' => $this->title, 'message' => $this->message,
            'url' => $notifiable->hasRole('admin') ? $this->adminUrl : $this->tenantUrl,
        ];
    }
}
