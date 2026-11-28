<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Contract extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * Các trường ngày tháng để Laravel tự động cast về đối tượng Carbon.
     */
    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'deposit' => 'decimal:0',
        'monthly_price' => 'decimal:0',
        'occupants' => 'integer',
        'terminated_at' => 'date',
        'deposit_refund' => 'decimal:0',
        'deposit_transferred' => 'integer',
        'signed_at' => 'datetime',
    ];

    public function allowedAdminStatuses(): array
    {
        if ($this->transferred_to_contract_id || $this->settlement()->exists()) {
            return [$this->status];
        }

        return match ($this->status) {
            'draft' => ['draft', 'cancelled'],
            'active' => ['active', 'expired', 'terminated'],
            'expired' => ['expired', 'active'],
            'terminated' => ['terminated', 'active'],
            default => ['cancelled'],
        };
    }

    public function bookingRequest()
    {
        return $this->hasOne(BookingRequest::class);
    }

    public function residents()
    {
        return $this->hasMany(ContractResident::class);
    }

    public function renewals()
    {
        return $this->hasMany(ContractRenewal::class)->orderByDesc('id');
    }

    public function handovers()
    {
        return $this->hasMany(RoomHandover::class)->orderByDesc('id');
    }

    public function monthlyPriceOn($date): int
    {
        $renewal = $this->renewals()->where('status', 'approved')->whereDate('effective_on', '<=', $date)
            ->reorder()->orderByDesc('effective_on')->orderByDesc('id')->first();

        return $renewal ? (int) $renewal->new_monthly_price : (int) $this->monthly_price;
    }

    public function getCurrentMonthlyPriceAttribute(): int
    {
        return $this->monthlyPriceOn(today());
    }

    public function scopeOngoing($query)
    {
        return $query->where(function ($query) {
            $query->where('contracts.status', 'active')
                ->orWhere(function ($query) {
                    $query->where('contracts.status', 'draft')->whereHas('bookingRequest', function ($query) {
                        $query->where('status', 'approved')->where('approved_at', '>=', now()->subHours(48));
                    });
                });
        });
    }

    /**
     * Mối quan hệ: Hợp đồng này ký cho phòng nào.
     */
    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * Mối quan hệ: Hợp đồng này là của khách thuê nào.
     */
    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Mối quan hệ: Dữ liệu ghi điện/nước liên quan đến hợp đồng này.
     */
    public function meterReadings()
    {
        return $this->hasMany(MeterReading::class);
    }

    /**
     * Mối quan hệ: Hóa đơn được tạo dựa trên hợp đồng này.
     */
    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function settlement()
    {
        return $this->hasOne(ContractSettlement::class);
    }
}
