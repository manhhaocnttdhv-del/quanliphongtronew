<?php

namespace App\Http\Controllers;

use App\Models\House;
use App\Models\Room;
use App\Models\RoomEquipment;
use App\Services\RoomEquipmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoomEquipmentController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'room_id' => 'nullable|integer|exists:rooms,id', 'house_id' => 'nullable|integer|exists:houses,id',
            'condition' => ['nullable', Rule::in(array_keys(RoomEquipment::CONDITIONS))], 'q' => 'nullable|string|max:100',
        ]);
        $isAdmin = $request->user()->hasRole('admin');
        $query = RoomEquipment::with('room.house')->orderBy('room_id')->orderBy('name');
        if (! $isAdmin) {
            $query->where('condition', '!=', 'retired')->whereHas('room.contracts', fn ($query) => $query->where('status', 'active')
                ->whereHas('tenant', fn ($query) => $query->where('user_id', $request->user()->id)));
        }
        $query->when($data['room_id'] ?? null, fn ($query, $id) => $query->where('room_id', $id))
            ->when($data['house_id'] ?? null, fn ($query, $id) => $query->whereHas('room', fn ($query) => $query->where('house_id', $id)))
            ->when($data['condition'] ?? null, fn ($query, $condition) => $query->where('condition', $condition))
            ->when($data['q'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('asset_code', 'like', '%'.$search.'%')));
        $equipment = $query->paginate(15)->withQueryString();
        $houses = $isAdmin ? House::orderBy('name')->get() : collect();

        return view('equipment.index', compact('equipment', 'isAdmin', 'houses'));
    }

    public function create(Request $request)
    {
        $request->validate(['room_id' => 'nullable|integer|exists:rooms,id']);
        $equipment = new RoomEquipment(['room_id' => $request->integer('room_id'), 'quantity' => 1, 'condition' => 'good']);
        $rooms = Room::with('house')->orderBy('house_id')->orderBy('name')->get();

        return view('equipment.form', compact('equipment', 'rooms'));
    }

    public function store(Request $request, RoomEquipmentService $service)
    {
        $data = $request->validate($this->rules($request));
        $room = Room::findOrFail($data['room_id']);
        unset($data['room_id']);
        $equipment = $service->save($room, $request->user(), $data);

        return redirect()->route('admin.equipment.show', $equipment)->with('success', 'Đã thêm thiết bị vào phòng.');
    }

    public function show(Request $request, RoomEquipment $equipment)
    {
        $isAdmin = $request->user()->hasRole('admin');
        if (! $isAdmin) {
            abort_unless($equipment->condition !== 'retired' && $equipment->room->contracts()->where('status', 'active')
                ->whereHas('tenant', fn ($query) => $query->where('user_id', $request->user()->id))->exists(), 403);
        }
        $equipment->load('room.house');
        $tickets = $equipment->maintenanceTickets()->with('updates.actor')
            ->when(! $isAdmin, fn ($query) => $query->whereHas('contract.tenant', fn ($query) => $query->where('user_id', $request->user()->id)))
            ->latest()->get();
        $events = $isAdmin ? $equipment->events()->with(['actor', 'maintenanceTicket'])->get() : collect();
        $contractId = $isAdmin ? null : $equipment->room->contracts()->where('status', 'active')
            ->whereHas('tenant', fn ($query) => $query->where('user_id', $request->user()->id))->value('id');

        return view('equipment.show', compact('equipment', 'isAdmin', 'tickets', 'events', 'contractId'));
    }

    public function edit(RoomEquipment $equipment)
    {
        $rooms = collect([$equipment->room->load('house')]);

        return view('equipment.form', compact('equipment', 'rooms'));
    }

    public function update(Request $request, RoomEquipment $equipment, RoomEquipmentService $service)
    {
        $data = $request->validate($this->rules($request, $equipment));
        unset($data['room_id']);
        $service->save($equipment->room, $request->user(), $data, $equipment);

        return redirect()->route('admin.equipment.show', $equipment)->with('success', 'Đã cập nhật thiết bị và lưu lịch sử.');
    }

    private function rules(Request $request, ?RoomEquipment $equipment = null): array
    {
        return [
            'room_id' => $equipment ? ['prohibited'] : ['required', 'integer', 'exists:rooms,id'],
            'asset_code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('room_equipment')->ignore($equipment?->id)],
            'name' => 'required|string|max:150', 'quantity' => 'required|integer|min:1|max:9999',
            'condition' => ['required', Rule::in(array_keys(RoomEquipment::CONDITIONS))],
            'serial_number' => 'nullable|string|max:100', 'purchased_on' => 'nullable|date|before_or_equal:today',
            'warranty_until' => array_filter(['nullable', 'date', $request->filled('purchased_on') ? 'after_or_equal:purchased_on' : null]),
            'notes' => 'nullable|string|max:3000',
        ];
    }
}
