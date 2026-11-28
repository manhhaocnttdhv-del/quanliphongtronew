<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Database\Seeders\CurrentMonthDemoSeeder;
use Illuminate\Console\Command;
use Throwable;

class RefreshDemoData extends Command
{
    protected $signature = 'demo:refresh-data';

    protected $description = 'Bổ sung dữ liệu mẫu tháng hiện tại trong database preview/demo/test, giữ nguyên lịch sử.';

    public function handle(CurrentMonthDemoSeeder $seeder): int
    {
        try {
            $result = $seeder->refresh(CarbonImmutable::now());
            $this->info('Kỳ '.$result['period'].': '.$result['invoices'].' hóa đơn mẫu mới / '.$result['demo_contracts'].' hợp đồng mẫu.');
            $this->info('Đã bổ sung phiếu thu, chi phí, sự cố, yêu cầu thuê và thông báo phù hợp kỳ hiện tại.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
