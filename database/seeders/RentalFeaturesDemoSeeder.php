<?php

namespace Database\Seeders;

use App\Models\Contract;
use App\Models\User;
use App\Services\ContractRenewalService;
use App\Services\ContractResidentService;
use App\Services\RoomEquipmentService;
use App\Services\RoomHandoverService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RentalFeaturesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $database = DB::selectOne('SELECT DATABASE() AS name')->name;
        if (! app()->environment(['local', 'testing'])
            || ! preg_match('/(?:^|_)(preview|demo|test)(?:_|$)/i', $database)) {
            throw new RuntimeException('Chỉ tạo dữ liệu mẫu trong database preview, demo hoặc test ở môi trường local/testing.');
        }
        $admin = User::role('admin')->where('email', 'admin@demo.com')->first();
        if (! $admin) {
            throw new RuntimeException('Cần tài khoản quản lý mẫu admin@demo.com.');
        }
        $count = DB::transaction(function () use ($admin) {
            $contracts = Contract::with(['room.house', 'tenant.user'])->where('status', 'active')
                ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())
                ->whereHas('tenant.user', fn ($query) => $query->where('email', 'like', '%@demo.com'))
                ->whereHas('room', fn ($query) => $query->where('status', 'rented')->whereHas('house', fn ($query) => $query->where('is_active', true)))
                ->orderBy('id')->get();
            foreach ($contracts as $contract) {
                foreach (['FAN' => 'Quạt treo tường', 'AC' => 'Điều hòa', 'LOCK' => 'Khóa cửa'] as $code => $name) {
                    $assetCode = 'DEMO-R'.$contract->room_id.'-'.$code;
                    if (! $contract->room->equipment()->where('asset_code', $assetCode)->exists()) {
                        app(RoomEquipmentService::class)->save($contract->room, $admin, [
                            'asset_code' => $assetCode, 'name' => $name, 'quantity' => 1, 'condition' => 'good',
                            'purchased_on' => $contract->start_date->toDateString(),
                            'warranty_until' => today()->addYear()->toDateString(), 'notes' => 'Thiết bị mẫu để thử luồng kiểm kê.',
                        ]);
                    }
                }
                if ($contract->room->max_occupants >= 2 && ! $contract->residents()->exists()) {
                    app(ContractResidentService::class)->save($contract, $admin, [
                        'full_name' => 'Người ở cùng mẫu', 'phone' => '0900000000', 'relationship' => 'Bạn cùng phòng',
                        'moved_in_on' => today()->toDateString(), 'notes' => 'Dữ liệu mẫu, thay bằng thông tin thực tế khi sử dụng.',
                    ]);
                }
                if (! $contract->handovers()->where('kind', 'checkin')->exists()) {
                    $latest = $contract->invoices()->monthly()->orderByDesc('year')->orderByDesc('month')->first();
                    $items = $contract->room->equipment()->where('condition', '!=', 'retired')->get()->map(fn ($equipment) => [
                        'equipment_id' => $equipment->id, 'quantity' => $equipment->quantity,
                        'condition' => $equipment->condition, 'note' => 'Cần kiểm tra thực tế trước khi xác nhận.',
                    ])->all();
                    app(RoomHandoverService::class)->saveDraft($contract, $admin, [
                        'kind' => 'checkin', 'handover_on' => today()->toDateString(),
                        'electricity_value' => $latest?->electricity_new ?? 0, 'water_value' => $latest?->water_new ?? 0,
                        'items' => $items, 'notes' => 'BẢN NHÁP MẪU: bổ sung ảnh và kiểm kê trước khi gửi xác nhận.',
                    ]);
                }
                if ($contract->tenant->user->email === 'tenant@demo.com' && ! $contract->renewals()->exists()) {
                    app(ContractRenewalService::class)->request($contract, $contract->tenant->user, [
                        'requested_end_date' => $contract->end_date->copy()->addMonthsNoOverflow(6)->toDateString(),
                        'tenant_note' => 'Yêu cầu mẫu để thử quy trình duyệt và xác nhận gia hạn.',
                    ]);
                }
            }

            return $contracts->count();
        }, 3);
        $this->command?->info('Đã bổ sung thiết bị, người ở cùng và bản nháp bàn giao cho '.$count.' hợp đồng demo. Không tạo xác nhận thay hai bên.');
    }
}
