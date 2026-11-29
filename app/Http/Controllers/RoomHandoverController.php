<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\RoomHandover;
use App\Models\RoomHandoverPhoto;
use App\Services\RentalAccess;
use App\Services\RoomEquipmentService;
use App\Services\RoomHandoverService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RoomHandoverController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['contract_id' => 'nullable|integer|exists:contracts,id', 'kind' => 'nullable|in:checkin,checkout']);
        $handovers = RoomHandover::with(['contract.room.house', 'contract.tenant.user'])
            ->when(! $request->user()->hasRole('admin'), fn ($query) => $query->whereNotNull('admin_confirmed_at')
                ->whereHas('contract.tenant', fn ($query) => $query->where('user_id', $request->user()->id)))
            ->when($request->filled('contract_id'), fn ($query) => $query->where('contract_id', $request->contract_id))
            ->when($request->filled('kind'), fn ($query) => $query->where('kind', $request->kind))
            ->latest()->paginate(15)->withQueryString();

        return view('handovers.index', compact('handovers'));
    }

    public function create(Request $request, Contract $contract)
    {
        $request->validate(['kind' => 'nullable|in:checkin,checkout']);
        $handover = new RoomHandover([
            'contract_id' => $contract->id, 'kind' => $request->input('kind', 'checkin'),
            'handover_on' => $contract->terminated_at ?? today(), 'electricity_value' => 0, 'water_value' => 0,
        ]);
        if ($handover->handover_on->lt($contract->start_date)) {
            $handover->handover_on = $contract->start_date;
        }
        if ($handover->kind === 'checkin' && $handover->handover_on->gt($contract->end_date)) {
            $handover->handover_on = $contract->end_date;
        }
        $latest = $contract->invoices()->monthly()->orderByDesc('year')->orderByDesc('month')->first();
        $handover->electricity_value = $latest?->electricity_new ?? 0;
        $handover->water_value = $latest?->water_new ?? 0;

        return $this->form($contract, $handover);
    }

    public function store(Request $request, Contract $contract, RoomHandoverService $service)
    {
        $handover = $service->saveDraft($contract, $request->user(), $request->validate($this->rules()));

        return redirect()->route('admin.handovers.show', $handover)->with('success', 'Đã lưu bản nháp. Kiểm tra lại rồi xác nhận gửi cho người thuê.');
    }

    public function edit(RoomHandover $handover)
    {
        abort_unless($handover->status === 'draft', 409, 'Biên bản đã gửi xác nhận, không được sửa nội dung.');

        return $this->form($handover->contract, $handover);
    }

    public function update(Request $request, RoomHandover $handover, RoomHandoverService $service)
    {
        $service->saveDraft($handover->contract, $request->user(), $request->validate($this->rules(true)), $handover);

        return redirect()->route('admin.handovers.show', $handover)->with('success', 'Đã cập nhật bản nháp bàn giao.');
    }

    public function show(Request $request, RoomHandover $handover)
    {
        $this->authorizeView($request, $handover);
        $handover->load(['photos', 'contract.room.house', 'adminConfirmer', 'tenantConfirmer']);

        return view('handovers.show', compact('handover'));
    }

    public function submit(Request $request, RoomHandover $handover, RoomHandoverService $service)
    {
        $data = $request->validate(['revision' => 'required|integer|min:1', 'confirmed' => 'required|accepted']);
        $service->submit($handover, $request->user(), $data['revision']);

        return redirect()->route('admin.handovers.show', $handover)->with('success', 'Đã xác nhận phía quản lý và gửi cho người thuê.');
    }

    public function respond(Request $request, RoomHandover $handover, RoomHandoverService $service)
    {
        $data = $request->validate([
            'decision' => 'required|in:confirm,dispute', 'digest' => 'required|string|size:64',
            'confirmed' => $request->input('decision') === 'confirm' ? 'required|accepted' : 'nullable',
            'tenant_response' => 'required_if:decision,dispute|nullable|string|min:3|max:2000',
        ]);
        $service->respond($handover, $request->user(), $data);

        return redirect()->route('tenant.handovers.show', $handover)->with('success', 'Đã gửi phản hồi bàn giao cho quản lý.');
    }

    public function cancel(Request $request, RoomHandover $handover, RoomHandoverService $service)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:2000']);
        $service->cancel($handover, $request->user(), $data['reason']);

        return redirect()->route('admin.handovers.show', $handover)->with('success', 'Đã huỷ biên bản, lịch sử vẫn được giữ.');
    }

    public function photo(Request $request, RoomHandover $handover, RoomHandoverPhoto $photo)
    {
        $this->authorizeView($request, $handover);
        abort_unless($photo->room_handover_id === $handover->id, 404);
        abort_unless(Storage::disk('private')->exists($photo->path), 404);

        return Storage::disk('private')->response($photo->path, $photo->original_name, [
            'Content-Type' => $photo->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function pdf(Request $request, RoomHandover $handover)
    {
        $this->authorizeView($request, $handover);
        $handover->load(['photos', 'adminConfirmer', 'tenantConfirmer']);
        $photos = $handover->photos->filter(fn ($photo) => Storage::disk('private')->exists($photo->path))->map(fn ($photo) => [
            'name' => $photo->original_name,
            'data' => 'data:'.$photo->mime.';base64,'.base64_encode(Storage::disk('private')->get($photo->path)),
        ]);

        return Pdf::loadView('handovers.pdf', compact('handover', 'photos'))->setPaper('a4')
            ->download('bien-ban-ban-giao-'.$handover->id.'.pdf');
    }

    private function authorizeView(Request $request, RoomHandover $handover): void
    {
        RentalAccess::authorize($request->user(), $handover->contract);
        abort_if(! $request->user()->hasRole('admin') && ! $handover->admin_confirmed_at, 404);
    }

    private function form(Contract $contract, RoomHandover $handover)
    {
        $contract->load(['room.house', 'tenant.user']);
        $inventory = app(RoomEquipmentService::class)->inventory($contract->room);

        return view('handovers.form', compact('contract', 'handover', 'inventory'));
    }

    private function rules(bool $editing = false): array
    {
        return [
            'kind' => ['required', 'in:checkin,checkout'], 'revision' => $editing ? 'required|integer|min:1' : 'nullable|integer|min:1',
            'handover_on' => 'required|date',
            'electricity_value' => 'required|numeric|min:0|max:9999999|decimal:0,2',
            'water_value' => 'required|numeric|min:0|max:9999999|decimal:0,2', 'notes' => 'nullable|string|max:5000',
            'items' => 'nullable|array|max:200',
            'items.*.equipment_id' => 'required|integer|distinct', 'items.*.quantity' => 'required|integer|min:0|max:9999',
            'items.*.condition' => ['required', Rule::in(array_keys(\App\Models\RoomEquipment::CONDITIONS))],
            'items.*.note' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:10', 'photos.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ];
    }
}
