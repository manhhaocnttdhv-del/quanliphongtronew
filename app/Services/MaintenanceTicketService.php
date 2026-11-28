<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\MaintenanceTicket;
use App\Models\Room;
use App\Models\RoomEquipment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\MaintenanceTicketUpdated;
use App\Notifications\NewMaintenanceTicketNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class MaintenanceTicketService
{
    public function create(Contract $contract, User $actor, array $data): MaintenanceTicket
    {
        return DB::transaction(function () use ($contract, $actor, $data) {
            Room::lockForUpdate()->findOrFail($contract->room_id);
            $contract = Contract::lockForUpdate()->findOrFail($contract->id);
            abort_unless($contract->tenant->user_id === $actor->id && $contract->status === 'active', 403);
            $equipment = null;
            if (! empty($data['room_equipment_id'])) {
                $equipment = RoomEquipment::lockForUpdate()->findOrFail($data['room_equipment_id']);
                if ($equipment->room_id !== $contract->room_id || $equipment->condition === 'retired') {
                    throw ValidationException::withMessages(['room_equipment_id' => 'Thiết bị không thuộc phòng đang thuê hoặc đã ngừng sử dụng.']);
                }
            }
            $ticket = MaintenanceTicket::create(array_merge($data, ['contract_id' => $contract->id, 'status' => 'pending']));
            $ticket->updates()->create(['actor_user_id' => $actor->id, 'to_status' => 'pending']);
            $equipment?->events()->create([
                'actor_user_id' => $actor->id, 'maintenance_ticket_id' => $ticket->id, 'action' => 'reported',
                'after' => ['status' => 'pending'], 'note' => $ticket->title,
            ]);
            $ticket->load(['contract.room', 'contract.tenant.user']);
            if (Setting::get('notify_maintenance', '1') === '1') {
                Notification::send(User::role('admin')->get(), new NewMaintenanceTicketNotification($ticket));
            }

            return $ticket;
        }, 3);
    }

    public function update(MaintenanceTicket $ticket, User $actor, array $data): void
    {
        DB::transaction(function () use ($ticket, $actor, $data) {
            $ticket = MaintenanceTicket::lockForUpdate()->findOrFail($ticket->id);
            $isAdmin = $actor->hasRole('admin');
            if (! $isAdmin) {
                abort_unless($ticket->contract->tenant->user_id === $actor->id, 403);
                if ($ticket->status !== 'pending') {
                    throw ValidationException::withMessages(['status' => 'Chỉ có thể huỷ phiếu khi đang chờ xử lý.']);
                }
                $data = ['status' => 'cancelled'];
            }
            $from = $ticket->status;
            $response = array_key_exists('admin_response', $data) ? ($data['admin_response'] ?: null) : $ticket->admin_response;
            if ($from === $data['status'] && $ticket->admin_response === $response) {
                return;
            }
            $ticket->update([
                'status' => $data['status'],
                'admin_response' => $response,
                'resolved_at' => $data['status'] === 'done' ? ($ticket->resolved_at ?? now()) : null,
            ]);
            $ticket->updates()->create([
                'actor_user_id' => $actor->id, 'from_status' => $from,
                'to_status' => $ticket->status, 'response' => $response,
            ]);
            $ticket->equipment?->events()->create([
                'actor_user_id' => $actor->id, 'maintenance_ticket_id' => $ticket->id, 'action' => 'repair_update',
                'before' => ['status' => $from], 'after' => ['status' => $ticket->status], 'note' => $response,
            ]);
            if ($isAdmin) {
                $ticket->contract->tenant->user?->notify(new MaintenanceTicketUpdated($ticket));
            } elseif (Setting::get('notify_maintenance', '1') === '1') {
                Notification::send(User::role('admin')->get(), new MaintenanceTicketUpdated($ticket));
            }
        }, 3);
    }
}
