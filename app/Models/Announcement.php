<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'is_pinned' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function scopePublished($query)
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function scopeVisibleTo($query, User $user)
    {
        $houseIds = Contract::ongoing()->whereHas('tenant', fn ($query) => $query->where('user_id', $user->id))
            ->join('rooms', 'rooms.id', '=', 'contracts.room_id')->select('rooms.house_id');

        return $query->published()->where(function ($query) use ($houseIds) {
            $query->whereNull('house_id')->orWhereIn('house_id', $houseIds);
        });
    }

    /**
     * Mối quan hệ: Thông báo thuộc về chi nhánh nào (null = toàn hệ thống).
     */
    public function house()
    {
        return $this->belongsTo(House::class);
    }

    /**
     * Mối quan hệ: Người đăng bản tin (Admin).
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
