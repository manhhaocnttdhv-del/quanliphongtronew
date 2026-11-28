<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractRenewal extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'previous_end_date' => 'date', 'requested_end_date' => 'date', 'new_end_date' => 'date',
        'effective_on' => 'date', 'previous_monthly_price' => 'integer', 'new_monthly_price' => 'integer',
        'reviewed_at' => 'datetime', 'accepted_at' => 'datetime', 'cancelled_at' => 'datetime',
    ];

    public const STATUSES = [
        'pending' => 'Chờ quản lý duyệt', 'offered' => 'Chờ người thuê xác nhận',
        'approved' => 'Đã gia hạn', 'rejected' => 'Đã từ chối', 'cancelled' => 'Đã huỷ',
    ];

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
