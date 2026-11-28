<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomHandoverPhoto extends Model
{
    protected $guarded = ['id'];

    public function handover()
    {
        return $this->belongsTo(RoomHandover::class, 'room_handover_id');
    }
}
