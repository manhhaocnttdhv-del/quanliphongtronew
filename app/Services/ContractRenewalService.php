<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\ContractRenewal;
use App\Models\Room;
use App\Models\User;
use App\Notifications\RentalWorkflowNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ContractRenewalService
{
    public function request(Contract $contract, User $actor, array $data): ContractRenewal
    {
        abort_unless($contract->tenant->user_id === $actor->id, 403);

        return DB::transaction(function () use ($contract, $actor, $data) {
            Room::lockForUpdate()->findOrFail($contract->room_id);
            $contract = Contract::lockForUpdate()->findOrFail($contract->id);
            $this->eligible($contract);
            if ($contract->renewals()->whereIn('status', ['pending', 'offered'])->exists()) {
                throw ValidationException::withMessages(['requested_end_date' => 'Hợp đồng đã có yêu cầu gia hạn đang xử lý.']);
            }
            $end = Carbon::parse($data['requested_end_date']);
            if ($end->lte($contract->end_date) || $end->gt($contract->end_date->copy()->addYears(5))) {
                throw ValidationException::withMessages(['requested_end_date' => 'Ngày mới phải sau ngày hết hạn và không quá 5 năm kể từ ngày hết hạn hiện tại.']);
            }
            $renewal = $contract->renewals()->create([
                'requested_by' => $actor->id, 'previous_end_date' => $contract->end_date,
                'previous_monthly_price' => $contract->monthlyPriceOn($contract->end_date),
                'requested_end_date' => $end, 'tenant_note' => $data['tenant_note'] ?? null, 'status' => 'pending',
            ]);
            Notification::send(User::role('admin')->get(), $this->notification($renewal, 'Có yêu cầu gia hạn hợp đồng mới'));

            return $renewal;
        }, 3);
    }

    public function review(ContractRenewal $renewal, User $actor, array $data): void
    {
        abort_unless($actor->hasRole('admin'), 403);
        DB::transaction(function () use ($renewal, $actor, $data) {
            $contract = $this->lockContract($renewal);
            $renewal = ContractRenewal::lockForUpdate()->findOrFail($renewal->id);
            if ($renewal->status !== 'pending') {
                throw ValidationException::withMessages(['renewal' => 'Yêu cầu này đã được xử lý.']);
            }
            $this->eligible($contract);
            $this->unchanged($contract, $renewal);
            $attributes = ['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'admin_note' => $data['admin_note'] ?? null];
            if ($data['decision'] === 'reject') {
                $attributes['status'] = 'rejected';
            } else {
                $nextDay = $contract->end_date->copy()->addDay();
                $effective = $nextDay->day === 1 ? $nextDay : $nextDay->copy()->addMonthNoOverflow()->startOfMonth();
                $end = Carbon::parse($data['new_end_date']);
                if ($end->lte($contract->end_date) || $end->lt($effective) || $end->gt($contract->end_date->copy()->addYears(5))) {
                    throw ValidationException::withMessages(['new_end_date' => 'Ngày kết thúc mới phải bao gồm kỳ áp dụng giá mới và không quá 5 năm.']);
                }
                $this->ensureUnbilled($contract, $effective);
                $attributes += [
                    'status' => 'offered', 'new_end_date' => $end, 'effective_on' => $effective,
                    'new_monthly_price' => $data['new_monthly_price'],
                ];
            }
            $renewal->update($attributes);
            $contract->tenant->user?->notify($this->notification($renewal,
                $renewal->status === 'offered' ? 'Mời xác nhận điều khoản gia hạn' : 'Yêu cầu gia hạn đã bị từ chối'));
        }, 3);
    }

    public function respond(ContractRenewal $renewal, User $actor, string $decision): void
    {
        abort_unless($renewal->contract->tenant->user_id === $actor->id, 403);
        DB::transaction(function () use ($renewal, $decision) {
            $contract = $this->lockContract($renewal);
            $renewal = ContractRenewal::lockForUpdate()->findOrFail($renewal->id);
            if ($renewal->status === 'approved' && $decision === 'accept') {
                return;
            }
            if (! in_array($renewal->status, ['pending', 'offered'], true)) {
                throw ValidationException::withMessages(['renewal' => 'Yêu cầu không còn chờ xử lý.']);
            }
            if ($decision === 'cancel') {
                $renewal->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                Notification::send(User::role('admin')->get(), $this->notification($renewal, 'Người thuê đã huỷ yêu cầu gia hạn'));

                return;
            }
            if ($renewal->status !== 'offered') {
                throw ValidationException::withMessages(['renewal' => 'Quản lý chưa gửi điều khoản gia hạn.']);
            }
            $this->eligible($contract);
            $this->unchanged($contract, $renewal);
            $this->ensureUnbilled($contract, $renewal->effective_on);
            $renewal->update(['status' => 'approved', 'accepted_at' => now()]);
            $contract->update(['end_date' => $renewal->new_end_date]);
            Notification::send(User::role('admin')->get(), $this->notification($renewal, 'Người thuê đã xác nhận gia hạn'));
        }, 3);
    }

    private function lockContract(ContractRenewal $renewal): Contract
    {
        Room::lockForUpdate()->findOrFail($renewal->contract->room_id);

        return Contract::lockForUpdate()->findOrFail($renewal->contract_id);
    }

    private function eligible(Contract $contract): void
    {
        RentalAccess::active($contract);
        if ($contract->end_date->lt(today()) || $contract->room->status !== 'rented'
            || ! $contract->room->house?->is_active
            || $contract->room->contracts()->whereKeyNot($contract->id)->whereIn('status', ['active', 'draft'])->exists()) {
            throw ValidationException::withMessages(['renewal' => 'Chỉ gia hạn hợp đồng còn hiệu lực, chưa hết hạn và phòng còn dành cho hợp đồng này.']);
        }
    }

    private function unchanged(Contract $contract, ContractRenewal $renewal): void
    {
        if (! $contract->end_date->equalTo($renewal->previous_end_date)) {
            throw ValidationException::withMessages(['renewal' => 'Thời hạn hợp đồng đã thay đổi. Hãy huỷ yêu cầu cũ và gửi lại.']);
        }
    }

    private function ensureUnbilled(Contract $contract, Carbon $effective): void
    {
        if ($contract->invoices()->monthly()->where(fn ($query) => $query->where('year', '>', $effective->year)
            ->orWhere(fn ($query) => $query->where('year', $effective->year)->where('month', '>=', $effective->month)))->exists()) {
            throw ValidationException::withMessages(['renewal' => 'Đã có hóa đơn từ kỳ áp dụng giá mới. Cần xử lý hóa đơn trước khi gia hạn để giữ đúng lịch sử tiền thuê.']);
        }
    }

    private function notification(ContractRenewal $renewal, string $title): RentalWorkflowNotification
    {
        return new RentalWorkflowNotification(
            $title, 'Hợp đồng #'.$renewal->contract_id.' · '.ContractRenewal::STATUSES[$renewal->status],
            route('admin.renewals.show', $renewal), route('tenant.renewals.show', $renewal)
        );
    }
}
