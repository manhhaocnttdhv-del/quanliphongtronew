<?php

namespace Database\Seeders;

use App\Models\Room;
use App\Models\User;
use App\Services\RoomEquipmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RoomEquipmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Chỉ bổ sung thiết bị mẫu ở môi trường local hoặc testing.');
        }

        $admin = User::role('admin')->where('email', 'admin@demo.com')->first()
            ?? User::role('admin')->orderBy('id')->first();
        if (! $admin) {
            throw new RuntimeException('Cần tạo tài khoản quản lý trước khi bổ sung thiết bị phòng.');
        }

        $basic = [
            'AC' => ['name' => 'Điều hòa', 'quantity' => 1, 'warranty_months' => 24],
            'FAN' => ['name' => 'Quạt treo tường', 'quantity' => 1, 'warranty_months' => 12],
            'LOCK' => ['name' => 'Khóa cửa', 'quantity' => 1],
            'LIGHT' => ['name' => 'Đèn LED', 'quantity' => 2],
            'WATER-HEATER' => ['name' => 'Bình nóng lạnh', 'quantity' => 1, 'warranty_months' => 24],
            'CURTAIN' => ['name' => 'Rèm cửa', 'quantity' => 1],
        ];
        $furnished = [
            'BED' => ['name' => 'Giường ngủ', 'quantity' => 1],
            'WARDROBE' => ['name' => 'Tủ quần áo', 'quantity' => 1],
            'FRIDGE' => ['name' => 'Tủ lạnh', 'quantity' => 1, 'warranty_months' => 24],
            'DESK' => ['name' => 'Bàn làm việc', 'quantity' => 1],
        ];

        $result = DB::transaction(function () use ($admin, $basic, $furnished) {
            $rooms = Room::inActiveBranch()->orderBy('id')->lockForUpdate()->get();
            $created = 0;
            $skipped = 0;
            $service = app(RoomEquipmentService::class);

            foreach ($rooms as $room) {
                $items = (int) $room->price >= 4000000 ? $basic + $furnished : $basic;
                $purchasedOn = today()->subMonths(6 + $room->id % 12)->startOfMonth();

                foreach ($items as $code => $item) {
                    // Share the existing demo codes without replacing edited or retired equipment.
                    $assetCode = 'DEMO-R'.$room->id.'-'.$code;
                    if ($room->equipment()->where(fn ($query) => $query
                        ->where('asset_code', $assetCode)->orWhere('name', $item['name']))->exists()) {
                        $skipped++;

                        continue;
                    }

                    $service->save($room, $admin, [
                        'asset_code' => $assetCode,
                        'name' => $item['name'],
                        'quantity' => $item['quantity'],
                        'condition' => $room->status === 'maintenance' && $code === 'FAN' ? 'repairing' : 'good',
                        'purchased_on' => $purchasedOn->toDateString(),
                        'warranty_until' => isset($item['warranty_months'])
                            ? $purchasedOn->copy()->addMonthsNoOverflow($item['warranty_months'])->toDateString()
                            : null,
                        'notes' => 'Thiết bị mẫu phục vụ đồ án. Kiểm tra hiện trạng thực tế trước khi bàn giao.',
                    ]);
                    $created++;
                }
            }

            return ['rooms' => $rooms->count(), 'created' => $created, 'skipped' => $skipped];
        }, 3);

        $this->command?->info("Đã thêm {$result['created']} thiết bị cho {$result['rooms']} phòng; giữ nguyên {$result['skipped']} thiết bị đã có.");
    }
}
