<?php

namespace Tests\Feature;

use App\Models\House;
use App\Models\Room;
use App\Models\RoomEquipment;
use App\Models\RoomEquipmentEvent;
use App\Models\User;
use App\Services\RoomEquipmentService;
use Database\Seeders\RoomEquipmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoomEquipmentSeederTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['email' => 'admin@demo.com']);
        $this->admin->assignRole('admin');
    }

    private function room(int $price = 2500000, string $status = 'available', bool $active = true): Room
    {
        $house = House::create(['name' => 'Chi nhánh kiểm thử', 'address' => 'Vinh, Nghệ An', 'is_active' => $active]);

        return Room::create([
            'house_id' => $house->id, 'name' => 'P101', 'price' => $price,
            'floor' => 1, 'area' => 25, 'max_occupants' => 2, 'status' => $status,
        ]);
    }

    public function test_seeder_adds_equipment_to_empty_rented_and_maintenance_rooms_at_active_branches(): void
    {
        $available = $this->room();
        $furnished = $this->room(4500000, 'rented');
        $maintenance = $this->room(2500000, 'maintenance');
        $inactive = $this->room(4500000, 'available', false);

        $this->seed(RoomEquipmentSeeder::class);

        $this->assertSame(6, $available->equipment()->count());
        $this->assertSame(10, $furnished->equipment()->count());
        $this->assertSame(6, $maintenance->equipment()->count());
        $this->assertSame(0, $inactive->equipment()->count());
        $this->assertSame(2, $available->equipment()->where('name', 'Đèn LED')->sole()->quantity);
        $this->assertSame('repairing', $maintenance->equipment()->where('name', 'Quạt treo tường')->sole()->condition);
        $airConditioner = $furnished->equipment()->where('name', 'Điều hòa')->sole();
        $this->assertTrue($airConditioner->warranty_until->gt($airConditioner->purchased_on));
        $this->assertSame($this->admin->id, $airConditioner->created_by);
        $this->assertSame(22, RoomEquipmentEvent::count());
    }

    public function test_reseeding_keeps_edited_retired_and_manually_entered_equipment_without_duplicate_history(): void
    {
        $room = $this->room();
        $manual = app(RoomEquipmentService::class)->save($room, $this->admin, [
            'asset_code' => 'MANUAL-AC-001', 'name' => 'Điều hòa', 'quantity' => 1, 'condition' => 'worn',
        ]);
        $this->seed(RoomEquipmentSeeder::class);
        $fan = $room->equipment()->where('name', 'Quạt treo tường')->sole();
        app(RoomEquipmentService::class)->save($room, $this->admin, [
            'condition' => 'retired', 'notes' => 'Đã loại bỏ, giữ nguyên lịch sử.',
        ], $fan);
        $events = RoomEquipmentEvent::count();

        $this->seed(RoomEquipmentSeeder::class);

        $this->assertSame(6, $room->equipment()->count());
        $this->assertSame($manual->id, $room->equipment()->where('name', 'Điều hòa')->sole()->id);
        $this->assertSame('worn', $manual->refresh()->condition);
        $this->assertSame('retired', $fan->refresh()->condition);
        $this->assertSame('Đã loại bỏ, giữ nguyên lịch sử.', $fan->notes);
        $this->assertSame($events, RoomEquipmentEvent::count());
    }

    public function test_demo_equipment_seeder_rejects_production(): void
    {
        $this->room();
        $this->assertSame(0, RoomEquipment::count());
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(RuntimeException::class);

        app(RoomEquipmentSeeder::class)->run();
    }
}
