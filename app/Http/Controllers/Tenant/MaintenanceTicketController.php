<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\BookingRequest;
use App\Models\Contract;
use App\Models\MaintenanceTicket;
use App\Services\MaintenanceTicketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MaintenanceTicketController extends Controller
{
    /**
     * Lấy hợp đồng đang hoạt động của Tenant hiện tại.
     */
    private function getActiveContract(?int $contractId = null)
    {
        $owned = Contract::whereHas('tenant', function ($q) {
            $q->where('user_id', Auth::id());
        })->where('status', 'active');

        return ($contractId ? (clone $owned)->whereKey($contractId)->first() : null) ?? $owned->first();
    }

    /**
     * Danh sách tất cả ticket sự cố của tenant.
     */
    public function index()
    {
        $user = Auth::user();

        $tickets = MaintenanceTicket::whereHas('contract.tenant', function ($q) use ($user) {
            $q->where('user_id', $user->id);
        })->with('contract.room')->latest()->paginate(10);

        $contract = $this->getActiveContract();
        $pendingBooking = BookingRequest::where('user_id', $user->id)->where('status', 'approved')
            ->where('approved_at', '>=', now()->subHours(48))
            ->whereHas('contract', fn ($query) => $query->where('status', 'draft'))
            ->latest('approved_at')->first();

        return view('tenant.maintenance-tickets.index', compact('tickets', 'contract', 'pendingBooking'));
    }

    /**
     * Form gửi báo cáo sự cố mới.
     */
    public function create(Request $request)
    {
        $request->validate(['contract_id' => 'nullable|integer', 'equipment_id' => 'nullable|integer']);
        $contract = $this->getActiveContract($request->integer('contract_id') ?: null);
        if (! $contract) {
            return redirect()->route('tenant.dashboard')->with('error', 'Bạn không có hợp đồng đang hoạt động để gửi báo cáo sự cố.');
        }
        $equipment = $contract->room->equipment()->where('condition', '!=', 'retired')->orderBy('name')->get();
        $selectedEquipmentId = $request->integer('equipment_id');

        return view('tenant.maintenance-tickets.create', compact('contract', 'equipment', 'selectedEquipmentId'));
    }

    /**
     * Lưu báo cáo sự cố mới.
     */
    public function store(Request $request, MaintenanceTicketService $service)
    {
        $request->validate(['contract_id' => 'nullable|integer']);
        $contract = $this->getActiveContract($request->integer('contract_id') ?: null);
        if (! $contract) {
            return redirect()->route('tenant.dashboard')->with('error', 'Không tìm thấy hợp đồng đang hoạt động.');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'priority' => 'required|in:low,medium,high',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'room_equipment_id' => 'nullable|integer|exists:room_equipment,id',
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('maintenance', 'public');
        }

        try {
            $service->create($contract, $request->user(), [
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'priority' => $validated['priority'],
                'image_path' => $imagePath,
                'room_equipment_id' => $validated['room_equipment_id'] ?? null,
            ]);
        } catch (Throwable $exception) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            throw $exception;
        }

        return redirect()->route('tenant.maintenance-tickets.index')
            ->with('success', 'Báo cáo sự cố của bạn đã được gửi! Quản lý sẽ xem xét và phản hồi sớm nhất.');
    }

    /**
     * Xem chi tiết một phiếu sự cố.
     */
    public function show(MaintenanceTicket $maintenanceTicket)
    {
        // Bảo vệ: chỉ xem ticket của chính mình
        if ($maintenanceTicket->contract->tenant->user_id !== Auth::id()) {
            abort(403, 'Bạn không có quyền xem phiếu sự cố này.');
        }

        $maintenanceTicket->load(['contract.room.house', 'updates.actor', 'equipment']);

        return view('tenant.maintenance-tickets.show', compact('maintenanceTicket'));
    }

    /**
     * Cập nhật (tenant chỉ có thể huỷ ticket khi còn đang pending).
     */
    public function update(Request $request, MaintenanceTicket $maintenanceTicket, MaintenanceTicketService $service)
    {
        if ($maintenanceTicket->contract->tenant->user_id !== Auth::id()) {
            abort(403);
        }

        $service->update($maintenanceTicket, $request->user(), ['status' => 'cancelled']);

        return redirect()->route('tenant.maintenance-tickets.index')->with('success', 'Đã huỷ phiếu báo cáo sự cố.');
    }
}
