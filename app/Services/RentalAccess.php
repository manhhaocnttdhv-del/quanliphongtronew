<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class RentalAccess
{
    public static function authorize(User $user, Contract $contract): void
    {
        abort_unless($user->hasRole('admin') || $contract->tenant->user_id === $user->id, 403);
    }

    public static function active(Contract $contract): void
    {
        if ($contract->status !== 'active' || $contract->settlement()->exists() || $contract->transferred_to_contract_id) {
            throw ValidationException::withMessages(['contract' => 'Hợp đồng không còn hoạt động hoặc đã bàn giao kết thúc.']);
        }
    }
}
