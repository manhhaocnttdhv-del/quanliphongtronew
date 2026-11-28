<?php

namespace App\Services;

class RentalReminderService
{
    public function send(): int
    {
        // Retain compatibility with previously configured jobs without sending reminders.
        return 0;
    }
}
