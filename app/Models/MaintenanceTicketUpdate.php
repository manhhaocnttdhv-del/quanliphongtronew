<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceTicketUpdate extends Model
{
    protected $guarded = ['id'];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
