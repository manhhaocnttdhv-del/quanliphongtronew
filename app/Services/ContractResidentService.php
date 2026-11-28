<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\ContractResident;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContractResidentService
{
    public function save(Contract $contract, User $actor, array $data, ?ContractResident $resident = null): ContractResident
    {
        RentalAccess::authorize($actor, $contract);

        return DB::transaction(function () use ($contract, $actor, $data, $resident) {
            $room = Room::lockForUpdate()->findOrFail($contract->room_id);
            $contract = Contract::lockForUpdate()->findOrFail($contract->id);
            RentalAccess::active($contract);
            $resident = $resident ? ContractResident::lockForUpdate()->findOrFail($resident->id) : new ContractResident;
            abort_if($resident->exists && $resident->contract_id !== $contract->id, 404);
            $before = $resident->exists ? $resident->recordAttributes() : null;
            $oldPresent = $contract->residents()->presentOn(today())->count();
            $resident->fill($data);
            $resident->contract_id = $contract->id;
            if (! $resident->exists) {
                $resident->created_by = $actor->id;
            }
            if ($resident->moved_in_on->lt($contract->start_date)
                || $resident->moved_in_on->gt(today())
                || $resident->moved_in_on->gt($contract->end_date)
                || ($resident->moved_out_on && ($resident->moved_out_on->lt($resident->moved_in_on)
                    || $resident->moved_out_on->gt($contract->end_date) || $resident->moved_out_on->gt(today())))) {
                throw ValidationException::withMessages(['moved_in_on' => 'Ngày vào/ra phải hợp lệ trong thời gian thuê và không ở tương lai.']);
            }
            // Check all overlapping stays, not just the number of people present today.
            $periods = $contract->residents()->where('id', '!=', $resident->id ?? 0)->get();
            $periods->push($resident);
            $events = [];
            foreach ($periods as $period) {
                if ($period->moved_out_on && $period->moved_out_on->lte($period->moved_in_on)) {
                    continue;
                }
                $events[] = [$period->moved_in_on->toDateString(), 1];
                if ($period->moved_out_on) {
                    $events[] = [$period->moved_out_on->toDateString(), -1];
                }
            }
            usort($events, fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
            $count = 1; // The contract holder is recorded separately.
            foreach ($events as [, $delta]) {
                $count += $delta;
                if ($count > $room->max_occupants) {
                    throw ValidationException::withMessages(['full_name' => 'Danh sách người ở vượt sức chứa của phòng (gồm cả người đứng tên).']);
                }
            }
            $resident->save();
            $after = $resident->recordAttributes();
            if ($before !== $after) {
                $resident->changes()->create(['actor_user_id' => $actor->id, 'before' => $before, 'after' => $after]);
                $present = $contract->residents()->presentOn(today())->count();
                $registered = max(1 + $present, (int) $contract->occupants - max(0, $oldPresent - $present));
                $contract->update(['occupants' => $registered]);
            }

            return $resident;
        }, 3);
    }

    public function closeStays(Contract $contract, $date, int $actor, ?Contract $destination = null): void
    {
        $this->validateClosingDate($contract, $date);
        foreach ($contract->residents()->presentOn($date)->lockForUpdate()->get() as $resident) {
            $before = $resident->recordAttributes();
            $resident->update(['moved_out_on' => $date]);
            $resident->changes()->create(['actor_user_id' => $actor, 'before' => $before, 'after' => $resident->recordAttributes()]);
            if ($destination) {
                $newResident = $destination->residents()->create(array_merge($before, [
                    'moved_in_on' => $date, 'moved_out_on' => null, 'created_by' => $actor,
                ]));
                $newResident->changes()->create(['actor_user_id' => $actor, 'before' => null, 'after' => $newResident->recordAttributes()]);
            }
        }
    }

    public function validateClosingDate(Contract $contract, $date): void
    {
        if ($contract->residents()->where(fn ($query) => $query->whereDate('moved_in_on', '>', $date)
            ->orWhereDate('moved_out_on', '>', $date))->exists()) {
            throw ValidationException::withMessages(['checkout_date' => 'Ngày kết thúc phải từ ngày lưu trú cuối cùng đã ghi nhận của người ở cùng.']);
        }
    }
}
