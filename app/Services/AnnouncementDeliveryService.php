<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AnnouncementPublished;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

class AnnouncementDeliveryService
{
    public function sync(Announcement $announcement): void
    {
        DB::transaction(function () use ($announcement) {
            $announcement = Announcement::lockForUpdate()->findOrFail($announcement->id);
            $recipients = User::role('tenant');
            if ($announcement->house_id) {
                $recipients->whereHas('tenant.contracts', function ($query) use ($announcement) {
                    $query->ongoing()->whereHas('room', fn ($query) => $query->where('house_id', $announcement->house_id));
                });
            }
            $users = $announcement->published_at && $announcement->published_at->lte(now())
                ? $recipients->get() : collect();
            $existing = $this->deliveries($announcement)->get();
            $ids = $users->pluck('id')->all();
            foreach ($existing as $notification) {
                if (! in_array($notification->notifiable_id, $ids)) {
                    $notification->delete();
                }
            }
            $message = new AnnouncementPublished($announcement);
            foreach ($users as $user) {
                $notification = $existing->firstWhere('notifiable_id', $user->id);
                if ($notification) {
                    // Keep the read state when an admin corrects an existing bulletin.
                    $notification->update(['data' => $message->toArray($user)]);
                } else {
                    $user->notify($message);
                }
            }
        }, 3);
    }

    public function remove(Announcement $announcement): void
    {
        $this->deliveries($announcement)->delete();
    }

    private function deliveries(Announcement $announcement)
    {
        return DatabaseNotification::where('type', AnnouncementPublished::class)
            ->where('notifiable_type', (new User)->getMorphClass())
            ->where('data->announcement_id', $announcement->id);
    }
}
