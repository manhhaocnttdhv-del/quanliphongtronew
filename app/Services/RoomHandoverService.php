<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Room;
use App\Models\RoomHandover;
use App\Models\User;
use App\Notifications\RentalWorkflowNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class RoomHandoverService
{
    public function saveDraft(Contract $contract, User $actor, array $data, ?RoomHandover $handover = null): RoomHandover
    {
        abort_unless($actor->hasRole('admin'), 403);
        $newPaths = [];
        try {
            return DB::transaction(function () use ($contract, $actor, $data, $handover, &$newPaths) {
                $room = Room::lockForUpdate()->findOrFail($contract->room_id);
                $contract = Contract::lockForUpdate()->findOrFail($contract->id);
                $handover = $handover ? RoomHandover::lockForUpdate()->findOrFail($handover->id) : new RoomHandover;
                abort_if($handover->exists && $handover->contract_id !== $contract->id, 404);
                if ($handover->exists && ($handover->status !== 'draft' || (int) $data['revision'] !== (int) $handover->revision)) {
                    throw ValidationException::withMessages(['handover' => 'Biên bản đã đổi hoặc đã gửi xác nhận. Vui lòng tải lại.']);
                }
                $kind = $handover->exists ? $handover->kind : $data['kind'];
                $date = Carbon::parse($data['handover_on']);
                $allowed = $contract->status === 'active'
                    || ($kind === 'checkout' && $contract->status === 'terminated' && ($contract->settlement()->exists() || $contract->transferred_to_contract_id));
                if (! $allowed || $date->lt($contract->start_date)
                    || ($contract->terminated_at && $date->toDateString() !== $contract->terminated_at->toDateString())) {
                    throw ValidationException::withMessages(['handover_on' => 'Hợp đồng phải còn hiệu lực để bàn giao. Ngày bàn giao không được trước ngày bắt đầu thuê và phải khớp ngày trả phòng nếu hợp đồng đã kết thúc.']);
                }
                if ($kind === 'checkin' && $date->gt($contract->end_date)) {
                    throw ValidationException::withMessages(['handover_on' => 'Ngày nhận phòng không được sau ngày kết thúc hợp đồng.']);
                }
                if ($kind === 'checkout' && $date->gt(today())) {
                    throw ValidationException::withMessages(['handover_on' => 'Chỉ lập biên bản trả phòng cho ngày đã đến, không chọn ngày trong tương lai.']);
                }
                if ($contract->handovers()->where('kind', $kind)->where('id', '!=', $handover->id ?? 0)
                    ->whereIn('status', ['draft', 'awaiting_tenant', 'completed'])->exists()) {
                    throw ValidationException::withMessages(['kind' => 'Đã có biên bản loại này đang xử lý hoặc đã xác nhận.']);
                }
                $equipmentService = app(RoomEquipmentService::class);
                $inventory = $equipmentService->inventory($room);
                $items = collect($data['items'] ?? [])->keyBy('equipment_id');
                $expectedIds = collect($inventory)->pluck('id')->sort()->values()->all();
                $actualIds = $items->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
                if ($expectedIds !== $actualIds) {
                    throw ValidationException::withMessages(['items' => 'Danh sách thiết bị đã thay đổi hoặc không thuộc phòng. Hãy mở lại form kiểm kê.']);
                }
                $snapshot = [
                    'contract_id' => $contract->id,
                    'room' => $room->name, 'house' => $room->house->name, 'address' => $room->house->address,
                    'tenant' => $contract->tenant->user->name, 'tenant_user_id' => $contract->tenant->user_id,
                    'start_date' => $contract->start_date->toDateString(), 'end_date' => $contract->end_date->toDateString(),
                    'monthly_price' => $contract->monthlyPriceOn($date),
                    'residents' => $contract->residents()->presentOn($date)->get()->map(fn ($resident) => [
                        'name' => $resident->full_name, 'moved_in_on' => $resident->moved_in_on->toDateString(),
                    ])->all(),
                    'items' => array_map(function ($equipment) use ($items) {
                        $observed = $items->get($equipment['id']);

                        return $equipment + [
                            'observed_quantity' => (int) $observed['quantity'],
                            'observed_condition' => $observed['condition'], 'inspection_note' => $observed['note'] ?? null,
                        ];
                    }, $inventory),
                ];
                if (! $handover->exists) {
                    $handover->contract_id = $contract->id;
                    $handover->kind = $kind;
                    $handover->created_by = $actor->id;
                    $handover->status = 'draft';
                    $handover->revision = 1;
                    $handover->supersedes_id = $contract->handovers()->where('kind', $kind)
                        ->whereIn('status', ['disputed', 'cancelled'])->value('id');
                } else {
                    $handover->revision++;
                }
                $handover->fill([
                    'handover_on' => $date, 'electricity_value' => $data['electricity_value'], 'water_value' => $data['water_value'],
                    'notes' => $data['notes'] ?? null, 'snapshot' => $snapshot, 'inventory_hash' => $equipmentService->hash($inventory),
                ])->save();
                $uploads = $data['photos'] ?? [];
                if ($handover->photos()->count() + count($uploads) > 10) {
                    throw ValidationException::withMessages(['photos' => 'Mỗi biên bản được đính kèm tối đa 10 ảnh.']);
                }
                foreach ($uploads as $file) {
                    $path = $file->store('handovers/'.$handover->id, 'private');
                    $newPaths[] = $path;
                    $handover->photos()->create([
                        'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
                        'mime' => $file->getMimeType(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                    ]);
                }

                return $handover;
            }, 1); // Uploads must not be replayed automatically on a transaction retry.
        } catch (Throwable $exception) {
            foreach ($newPaths as $path) {
                Storage::disk('private')->delete($path);
            }
            throw $exception;
        }
    }

    public function submit(RoomHandover $handover, User $actor, int $revision): void
    {
        abort_unless($actor->hasRole('admin'), 403);
        DB::transaction(function () use ($handover, $actor, $revision) {
            $room = Room::lockForUpdate()->findOrFail($handover->contract->room_id);
            $contract = Contract::lockForUpdate()->findOrFail($handover->contract_id);
            $handover = RoomHandover::lockForUpdate()->findOrFail($handover->id);
            if ($handover->status !== 'draft' || (int) $handover->revision !== $revision) {
                throw ValidationException::withMessages(['handover' => 'Biên bản đã thay đổi hoặc đã được gửi.']);
            }
            if ($handover->kind === 'checkout' && $handover->handover_on->gt(today())) {
                throw ValidationException::withMessages(['handover_on' => 'Chỉ xác nhận biên bản trả phòng khi ngày trả phòng đã đến.']);
            }
            $allowed = $contract->status === 'active'
                || ($handover->kind === 'checkout' && $contract->status === 'terminated'
                    && ($contract->settlement()->exists() || $contract->transferred_to_contract_id));
            if (! $allowed || $handover->handover_on->lt($contract->start_date)
                || ($handover->kind === 'checkin' && $handover->handover_on->gt($contract->end_date))
                || ($contract->terminated_at && ! $handover->handover_on->equalTo($contract->terminated_at))) {
                throw ValidationException::withMessages(['handover' => 'Trạng thái hoặc ngày kết thúc hợp đồng đã đổi. Hãy kiểm tra lại biên bản.']);
            }
            $service = app(RoomEquipmentService::class);
            if ($service->hash($service->inventory($room)) !== $handover->inventory_hash) {
                throw ValidationException::withMessages(['items' => 'Thiết bị trong phòng đã thay đổi. Hãy sửa và kiểm kê lại bản nháp trước khi xác nhận.']);
            }
            $snapshot = $handover->snapshot;
            $snapshot['admin_confirmed_name'] = $actor->name;
            $handover->snapshot = $snapshot;
            $photos = $handover->photos()->get(['id', 'sha256'])->toArray();
            $digest = hash('sha256', json_encode([
                $handover->snapshot, $handover->handover_on->toDateString(), $handover->kind,
                $handover->electricity_value, $handover->water_value, $handover->notes, $photos, $revision,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $handover->update([
                'status' => 'awaiting_tenant', 'admin_confirmed_by' => $actor->id,
                'admin_confirmed_at' => now(), 'digest' => $digest,
            ]);
            $handover->contract->tenant->user?->notify($this->notification($handover, 'Mời xác nhận biên bản bàn giao phòng'));
        }, 3);
    }

    public function respond(RoomHandover $handover, User $actor, array $data): void
    {
        abort_unless($handover->contract->tenant->user_id === $actor->id, 403);
        DB::transaction(function () use ($handover, $actor, $data) {
            Room::lockForUpdate()->findOrFail($handover->contract->room_id);
            Contract::lockForUpdate()->findOrFail($handover->contract_id);
            $handover = RoomHandover::lockForUpdate()->findOrFail($handover->id);
            if (! $handover->digest || ! hash_equals($handover->digest, $data['digest'])) {
                throw ValidationException::withMessages(['handover' => 'Nội dung biên bản đã thay đổi. Vui lòng mở lại để kiểm tra.']);
            }
            if ($handover->status === 'completed' && $data['decision'] === 'confirm') {
                return;
            }
            if ($handover->status !== 'awaiting_tenant') {
                throw ValidationException::withMessages(['handover' => 'Biên bản không còn chờ xác nhận.']);
            }
            if ($handover->admin_confirmed_by === $actor->id) {
                throw ValidationException::withMessages(['handover' => 'Hai bên cần xác nhận bằng hai tài khoản riêng.']);
            }
            $confirmed = $data['decision'] === 'confirm';
            $handover->update([
                'status' => $confirmed ? 'completed' : 'disputed', 'responded_at' => now(),
                'tenant_response' => $data['tenant_response'] ?? null,
                'tenant_confirmed_at' => $confirmed ? now() : null, 'tenant_confirmed_by' => $confirmed ? $actor->id : null,
            ]);
            Notification::send(User::role('admin')->get(), $this->notification($handover,
                $confirmed ? 'Người thuê đã xác nhận bàn giao' : 'Người thuê yêu cầu điều chỉnh biên bản'));
        }, 3);
    }

    public function cancel(RoomHandover $handover, User $actor, string $reason): void
    {
        abort_unless($actor->hasRole('admin'), 403);
        DB::transaction(function () use ($handover, $reason) {
            Room::lockForUpdate()->findOrFail($handover->contract->room_id);
            Contract::lockForUpdate()->findOrFail($handover->contract_id);
            $handover = RoomHandover::lockForUpdate()->findOrFail($handover->id);
            if ($handover->status === 'completed' || $handover->status === 'cancelled') {
                throw ValidationException::withMessages(['handover' => 'Không thể huỷ biên bản đã hoàn tất hoặc đã huỷ.']);
            }
            $wasPublished = $handover->status !== 'draft';
            $handover->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            if ($wasPublished) {
                $handover->contract->tenant->user?->notify($this->notification($handover, 'Quản lý đã huỷ biên bản bàn giao'));
            }
        }, 3);
    }

    private function notification(RoomHandover $handover, string $title): RentalWorkflowNotification
    {
        return new RentalWorkflowNotification(
            $title, 'Hợp đồng #'.$handover->contract_id.' · '.RoomHandover::KINDS[$handover->kind],
            route('admin.handovers.show', $handover), route('tenant.handovers.show', $handover)
        );
    }
}
