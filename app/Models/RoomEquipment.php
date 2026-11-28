<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomEquipment extends Model
{
    protected $table = 'room_equipment';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'purchased_on' => 'date', 'warranty_until' => 'date'];

    public const CONDITIONS = [
        'good' => 'Hoạt động tốt', 'worn' => 'Đã hao mòn', 'broken' => 'Hư hỏng',
        'repairing' => 'Đang sửa', 'retired' => 'Ngừng sử dụng',
    ];

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function events()
    {
        return $this->hasMany(RoomEquipmentEvent::class)->orderByDesc('id');
    }

    public function maintenanceTickets()
    {
        return $this->hasMany(MaintenanceTicket::class);
    }

    public function inventoryAttributes(): array
    {
        return [
            'id' => $this->id, 'asset_code' => $this->asset_code, 'name' => $this->name,
            'quantity' => $this->quantity, 'condition' => $this->condition,
            'serial_number' => $this->serial_number, 'purchased_on' => $this->purchased_on?->toDateString(),
            'warranty_until' => $this->warranty_until?->toDateString(), 'notes' => $this->notes,
        ];
    }
}
