<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\MaintenanceTicket;
use App\Models\MeterReading;
use App\Models\Room;
use App\Models\User;
use App\Services\AnnouncementDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CurrentMonthDemoSeeder extends Seeder
{
    public function run(): void
    {
        $result = $this->refresh(CarbonImmutable::now());
        $this->command?->info('Đã bổ sung dữ liệu mẫu kỳ '.$result['period'].': '.$result['invoices'].' hóa đơn mới.');
    }

    public function refresh(CarbonImmutable $asOf): array
    {
        $database = DB::connection()->getDatabaseName();
        if (! app()->environment(['local', 'testing'])
            || ! preg_match('/(?:^|_)(preview|demo|test)(?:_|$)/i', $database)) {
            throw new RuntimeException('Chỉ cập nhật dữ liệu mẫu trong database preview, demo hoặc test ở môi trường local/testing.');
        }
        if ($asOf->isFuture()) {
            throw new RuntimeException('Ngày dữ liệu mẫu không được ở tương lai.');
        }

        return DB::transaction(function () use ($asOf) {
            $period = $asOf->startOfMonth();
            $admin = User::role('admin')->where('email', 'admin@demo.com')->first();
            $contracts = Contract::where('status', 'active')->whereDate('start_date', '<=', $asOf)
                ->whereDate('end_date', '>=', $period)
                ->whereHas('tenant.user', fn ($query) => $query->where('email', 'like', '%@demo.com'))
                ->with(['room.services', 'tenant.user'])->orderBy('id')->get();
            if ($contracts->isEmpty()) {
                return ['period' => $period->format('m/Y'), 'invoices' => 0, 'demo_contracts' => 0];
            }
            $created = 0;
            foreach ($contracts as $index => $candidate) {
                Room::whereKey($candidate->room_id)->lockForUpdate()->firstOrFail();
                $contract = Contract::lockForUpdate()->findOrFail($candidate->id);
                if ($contract->invoices()->monthly()->where('year', $period->year)->where('month', $period->month)->exists()) {
                    continue;
                }
                $room = $candidate->room;
                $fees = ['electricity_fee' => 0, 'water_fee' => 0, 'service_fee' => 0];
                foreach ($room->services as $service) {
                    if (! $service->is_active || ! $service->pivot->is_active) {
                        continue;
                    }
                    $rate = (int) ($service->pivot->custom_price ?? $service->price);
                    if (! in_array($service->type, ['electricity', 'water'], true)) {
                        $fees['service_fee'] += $rate;

                        continue;
                    }
                    $prefix = $service->type;
                    $reading = MeterReading::where('room_id', $room->id)->where('service_id', $service->id)
                        ->where('year', $period->year)->where('month', $period->month)->first();
                    if (! $reading) {
                        $previous = MeterReading::where('room_id', $room->id)->where('service_id', $service->id)
                            ->where(fn ($query) => $query->where('year', '<', $period->year)->orWhere(
                                fn ($query) => $query->where('year', $period->year)->where('month', '<', $period->month)
                            ))->orderByDesc('year')->orderByDesc('month')->first();
                        $old = (float) ($previous?->new_value ?? ($prefix === 'electricity' ? 100 : 10));
                        $usage = $prefix === 'electricity' ? 65 + ($index % 5) * 11 : 4 + $index % 4;
                        $reading = MeterReading::create([
                            'room_id' => $room->id, 'contract_id' => $contract->id, 'service_id' => $service->id,
                            'month' => $period->month, 'year' => $period->year,
                            'old_value' => $old, 'new_value' => $old + $usage, 'unit_price' => $rate,
                            'total_amount' => (int) round($usage * $rate),
                            'created_at' => $period, 'updated_at' => $period,
                        ]);
                    }
                    $fees[$prefix.'_old'] = $reading->old_value;
                    $fees[$prefix.'_new'] = $reading->new_value;
                    $fees[$prefix.'_usage'] = (float) $reading->new_value - (float) $reading->old_value;
                    $fees[$prefix.'_fee'] = (int) $reading->total_amount;
                }
                $periodPrice = $contract->monthlyPriceOn($period);
                $total = $periodPrice + $fees['electricity_fee'] + $fees['water_fee'] + $fees['service_fee'];
                $paid = match ($index % 5) {
                    0, 1, 2 => $total,
                    3 => (int) (floor($total / 200000) * 100000),
                    default => 0,
                };
                $due = $period->day($index % 5 === 3 ? min(28, $period->daysInMonth) : 10);
                $invoice = Invoice::create($fees + [
                    'contract_id' => $contract->id, 'type' => 'monthly',
                    'month' => $period->month, 'year' => $period->year, 'room_fee' => $periodPrice,
                    'total' => $total, 'paid_amount' => $paid, 'debt' => $total - $paid,
                    'due_date' => $due, 'status' => $paid >= $total ? 'paid' : ($due->lt($asOf->startOfDay()) ? 'overdue' : ($paid ? 'partial' : 'unpaid')),
                    'notes' => '[DEMO-'.$period->format('Ym').'] Dữ liệu minh họa vận hành tháng '.$period->format('m/Y').'.',
                    'created_at' => $period, 'updated_at' => $asOf,
                ]);
                if ($paid > 0) {
                    $paidAt = $period->day(min($asOf->day, 4 + $index))->setTime(9, 0);
                    if ($paidAt->gt($asOf)) {
                        $paidAt = $asOf;
                    }
                    $invoice->payments()->create([
                        'amount' => $paid, 'method' => $index % 2 ? 'cash' : 'transfer',
                        'reference_code' => 'DEMO-'.$period->format('Ym').'-INV-'.$invoice->id,
                        'kind' => 'receipt', 'requires_review' => false,
                        'paid_at' => $paidAt, 'received_by' => 'Admin demo',
                        'note' => 'Phiếu thu minh họa, không phải giao dịch ngân hàng.',
                        'created_at' => $paidAt, 'updated_at' => $paidAt,
                    ]);
                }
                $created++;
            }
            // Preserve money and receipts, only make overdue labels match the sample dates.
            Invoice::whereHas('contract.tenant.user', fn ($query) => $query->where('email', 'like', '%@demo.com'))
                ->whereNull('voided_at')->where('debt', '>', 0)->whereDate('due_date', '<', $asOf->toDateString())
                ->whereIn('status', ['unpaid', 'partial'])->update(['status' => 'overdue']);

            $houseIds = $contracts->pluck('room.house_id')->unique()->values();
            if ($admin) {
                foreach ($houseIds as $index => $houseId) {
                    foreach ([
                        ['category' => 'cleaning', 'amount' => 450000 + $index * 100000, 'description' => 'Vệ sinh hành lang và khu vực chung', 'day' => 5],
                        ['category' => 'repair', 'amount' => 320000 + $index * 80000, 'description' => 'Thay vòi nước và kiểm tra hệ thống điện', 'day' => 18],
                    ] as $expense) {
                        $reference = 'DEMO-'.$period->format('Ym').'-'.$houseId.'-'.$expense['category'];
                        Expense::firstOrCreate(['reference' => $reference], [
                            'submission_key' => (string) Str::uuid(), 'house_id' => $houseId,
                            'category' => $expense['category'], 'amount' => $expense['amount'],
                            'description' => $expense['description'].' tháng '.$period->format('m/Y'),
                            'spent_on' => $period->day(min($asOf->day, $expense['day'])),
                            'created_by' => $admin->id, 'created_at' => $asOf, 'updated_at' => $asOf,
                        ]);
                    }
                }
            }
            foreach ($contracts->take(3) as $index => $contract) {
                $title = ['Vòi nước phòng tắm bị rò', 'Đèn hành lang trước phòng không sáng', 'Khóa cửa phòng bị kẹt'][$index].' ('.$period->format('m/Y').')';
                $ticket = MaintenanceTicket::firstOrCreate(['contract_id' => $contract->id, 'title' => $title], [
                    'description' => 'Nhờ quản lý kiểm tra và bố trí sửa chữa tại phòng '.$contract->room->name.'.',
                    'priority' => $index === 0 ? 'high' : 'medium',
                    'status' => ['pending', 'in_progress', 'done'][$index],
                    'admin_response' => [null, 'Đã tiếp nhận, thợ sẽ liên hệ trước khi đến phòng.', 'Đã thay bộ khóa và kiểm tra hoạt động.'][$index],
                    'resolved_at' => $index === 2 ? $asOf : null, 'created_at' => $asOf->subHours(2), 'updated_at' => $asOf,
                ]);
                if ($ticket->wasRecentlyCreated) {
                    $ticket->updates()->create([
                        'actor_user_id' => $contract->tenant->user_id, 'to_status' => 'pending',
                        'created_at' => $ticket->created_at, 'updated_at' => $ticket->created_at,
                    ]);
                    if ($index > 0) {
                        $ticket->updates()->create([
                            'actor_user_id' => $admin?->id, 'from_status' => 'pending',
                            'to_status' => $ticket->status, 'response' => $ticket->admin_response,
                            'created_at' => $asOf, 'updated_at' => $asOf,
                        ]);
                    }
                }
            }

            $maintenanceDay = $asOf->addDays(2);
            $announcements = [
                [
                    'legacy' => '⚠️ Cúp nước ngày 15/04 từ 8h - 12h',
                    'title' => 'Lịch kiểm tra đường nước tháng '.$period->format('m/Y'),
                    'content' => 'Ban quản lý dự kiến kiểm tra đường nước ngày '.$maintenanceDay->format('d/m/Y').' từ 08:00 đến 09:00. Vui lòng chuẩn bị nước sinh hoạt và giữ lối đi thông thoáng.',
                    'type' => 'warning',
                ],
                [
                    'legacy' => 'Thông báo nâng giá điện từ tháng tới',
                    'title' => 'Đối chiếu chỉ số điện nước tháng '.$period->format('m/Y'),
                    'content' => 'Mời người thuê kiểm tra chỉ số điện nước trên hóa đơn tháng '.$period->format('m/Y').'. Nếu có sai lệch, vui lòng liên hệ quản lý trước ngày '.$maintenanceDay->format('d/m/Y').'.',
                    'type' => 'notice',
                ],
            ];
            foreach ($announcements as $data) {
                $announcement = Announcement::where('title', $data['title'])->first()
                    ?? Announcement::where('title', $data['legacy'])->first();
                if (! $announcement) {
                    $announcement = new Announcement;
                }
                if (! $announcement->exists || $announcement->title === $data['legacy']) {
                    $announcement->fill([
                        'title' => $data['title'], 'content' => $data['content'], 'type' => $data['type'],
                        'house_id' => null, 'published_at' => $asOf, 'is_pinned' => true,
                    ])->save();
                    app(AnnouncementDeliveryService::class)->sync($announcement);
                }
            }

            if ($admin) {
                $rooms = Room::available()->inActiveBranch()->whereIn('house_id', $houseIds)->orderBy('id')->take(2)->get();
                foreach ($rooms as $index => $room) {
                    $user = User::firstOrCreate(['email' => 'customer-current-'.($index + 1).'@demo.com'], [
                        'name' => ['Nguyễn Minh Khánh', 'Trần Ngọc Linh'][$index],
                        'password' => 'password',
                    ]);
                    $user->assignRole('customer');
                    if ($user->bookingRequests()->where('room_id', $room->id)->where('status', 'pending')->exists()) {
                        continue;
                    }
                    $user->bookingRequests()->firstOrCreate([
                        'room_id' => $room->id, 'customer_note' => 'Đăng ký thuê kỳ '.$period->format('m/Y'),
                    ], [
                        'cccd' => sprintf('990%09d', $user->id), 'phone' => '09000000'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                        'desired_move_in_date' => $asOf->addDays(3), 'desired_occupants' => 1,
                        'desired_lease_months' => 12, 'status' => 'pending',
                        'created_at' => $asOf->subHours($index), 'updated_at' => $asOf,
                    ]);
                }
            }

            return ['period' => $period->format('m/Y'), 'invoices' => $created, 'demo_contracts' => $contracts->count()];
        }, 3);
    }
}
