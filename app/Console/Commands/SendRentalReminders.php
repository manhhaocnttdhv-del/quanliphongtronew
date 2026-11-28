<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SendRentalReminders extends Command
{
    protected $signature = 'rentals:send-reminders';

    protected $description = 'Lệnh tương thích: chức năng nhắc hạn đã được gỡ bỏ.';

    public function handle(): int
    {
        $this->info('Chức năng nhắc hạn đã được gỡ bỏ. Không gửi thông báo.');

        return self::SUCCESS;
    }
}
