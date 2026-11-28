<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomHandover extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'snapshot' => 'array', 'handover_on' => 'date', 'electricity_value' => 'decimal:2', 'water_value' => 'decimal:2',
        'admin_confirmed_at' => 'datetime', 'tenant_confirmed_at' => 'datetime',
        'responded_at' => 'datetime', 'cancelled_at' => 'datetime',
    ];

    public const KINDS = ['checkin' => 'Nhận phòng', 'checkout' => 'Trả phòng'];

    public const STATUSES = [
        'draft' => 'Bản nháp', 'awaiting_tenant' => 'Chờ người thuê xác nhận',
        'completed' => 'Hai bên đã xác nhận', 'disputed' => 'Người thuê yêu cầu điều chỉnh', 'cancelled' => 'Đã huỷ',
    ];

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function photos()
    {
        return $this->hasMany(RoomHandoverPhoto::class)->orderBy('id');
    }

    public function adminConfirmer()
    {
        return $this->belongsTo(User::class, 'admin_confirmed_by');
    }

    public function tenantConfirmer()
    {
        return $this->belongsTo(User::class, 'tenant_confirmed_by');
    }
}
