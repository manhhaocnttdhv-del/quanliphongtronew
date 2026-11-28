<?php

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class AnnouncementPublished extends Notification
{
    public function __construct(public Announcement $announcement)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'announcement',
            'announcement_id' => $this->announcement->id,
            'icon' => 'fas fa-bullhorn',
            'color' => $this->announcement->type === 'warning' ? 'text-danger' : 'text-info',
            'title' => $this->announcement->title,
            'message' => Str::limit($this->announcement->content, 160),
            'url' => route('tenant.announcements.show', $this->announcement),
        ];
    }
}
