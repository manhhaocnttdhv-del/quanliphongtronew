<?php

namespace App\Services;

use App\Models\Room;
use App\Models\RoomEquipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RoomEquipmentService
{
    public function save(Room $room, User $actor, array $data, ?RoomEquipment $equipment = null): RoomEquipment
    {
        abort_unless($actor->hasRole('admin'), 403);

        return DB::transaction(function () use ($room, $actor, $data, $equipment) {
            Room::lockForUpdate()->findOrFail($room->id);
            $equipment = $equipment ? RoomEquipment::lockForUpdate()->findOrFail($equipment->id) : new RoomEquipment;
            abort_if($equipment->exists && $equipment->room_id !== $room->id, 404);
            $before = $equipment->exists ? $equipment->inventoryAttributes() : null;
            $equipment->fill($data);
            $equipment->room_id = $room->id;
            if (! $equipment->exists) {
                $equipment->created_by = $actor->id;
            }
            $equipment->save();
            $after = $equipment->inventoryAttributes();
            if ($before !== $after) {
                $equipment->events()->create([
                    'actor_user_id' => $actor->id, 'action' => $before ? 'updated' : 'created',
                    'before' => $before, 'after' => $after, 'note' => $data['notes'] ?? null,
                ]);
            }

            return $equipment;
        }, 3);
    }

    public function inventory(Room $room): array
    {
        return $room->equipment()->where('condition', '!=', 'retired')->orderBy('id')->get()
            ->map(fn ($equipment) => $equipment->inventoryAttributes())->all();
    }

    public function hash(array $inventory): string
    {
        return hash('sha256', json_encode($inventory, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
