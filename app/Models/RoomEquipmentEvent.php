<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomEquipmentEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['before' => 'array', 'after' => 'array'];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function maintenanceTicket()
    {
        return $this->belongsTo(MaintenanceTicket::class);
    }
}
