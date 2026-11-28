<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractResident extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['birthday' => 'date', 'moved_in_on' => 'date', 'moved_out_on' => 'date'];

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function changes()
    {
        return $this->hasMany(ContractResidentChange::class)->orderByDesc('id');
    }

    public function scopePresentOn($query, $date)
    {
        return $query->whereDate('moved_in_on', '<=', $date)->where(
            fn ($query) => $query->whereNull('moved_out_on')->orWhereDate('moved_out_on', '>', $date)
        );
    }

    public function recordAttributes(): array
    {
        return [
            'full_name' => $this->full_name, 'phone' => $this->phone,
            'birthday' => $this->birthday?->toDateString(), 'relationship' => $this->relationship,
            'moved_in_on' => $this->moved_in_on?->toDateString(),
            'moved_out_on' => $this->moved_out_on?->toDateString(), 'notes' => $this->notes,
        ];
    }
}
