<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractRenewal;
use App\Services\ContractRenewalService;
use App\Services\RentalAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContractRenewalController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['status' => ['nullable', Rule::in(array_keys(ContractRenewal::STATUSES))]]);
        $renewals = ContractRenewal::with(['contract.room.house', 'contract.tenant.user'])
            ->when(! $request->user()->hasRole('admin'), fn ($query) => $query->whereHas('contract.tenant', fn ($query) => $query->where('user_id', $request->user()->id)))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->latest()->paginate(15)->withQueryString();

        return view('renewals.index', compact('renewals'));
    }

    public function create(Request $request, Contract $contract)
    {
        abort_unless($contract->tenant->user_id === $request->user()->id, 403);
        RentalAccess::active($contract);

        return view('renewals.create', compact('contract'));
    }

    public function store(Request $request, Contract $contract, ContractRenewalService $service)
    {
        abort_unless($contract->tenant->user_id === $request->user()->id, 403);
        $data = $request->validate(['requested_end_date' => 'required|date', 'tenant_note' => 'nullable|string|max:2000']);
        $renewal = $service->request($contract, $request->user(), $data);

        return redirect()->route('tenant.renewals.show', $renewal)->with('success', 'Đã gửi yêu cầu gia hạn đến quản lý.');
    }

    public function show(Request $request, ContractRenewal $renewal)
    {
        RentalAccess::authorize($request->user(), $renewal->contract);
        $renewal->load(['contract.room.house', 'contract.tenant.user', 'reviewer']);

        return view('renewals.show', compact('renewal'));
    }

    public function review(Request $request, ContractRenewal $renewal, ContractRenewalService $service)
    {
        $data = $request->validate([
            'decision' => 'required|in:offer,reject',
            'new_end_date' => 'required_if:decision,offer|nullable|date',
            'new_monthly_price' => 'required_if:decision,offer|nullable|integer|min:0|max:99999999999',
            'admin_note' => 'required_if:decision,reject|nullable|string|max:2000',
        ]);
        $service->review($renewal, $request->user(), $data);

        return redirect()->route('admin.renewals.show', $renewal)->with('success', 'Đã xử lý và gửi thông báo cho người thuê.');
    }

    public function respond(Request $request, ContractRenewal $renewal, ContractRenewalService $service)
    {
        $data = $request->validate([
            'decision' => 'required|in:accept,cancel',
            'confirmed' => $request->input('decision') === 'accept' ? 'required|accepted' : 'nullable',
        ]);
        $service->respond($renewal, $request->user(), $data['decision']);

        return redirect()->route('tenant.renewals.show', $renewal)->with('success', $data['decision'] === 'accept' ? 'Đã xác nhận và gia hạn hợp đồng.' : 'Đã huỷ yêu cầu gia hạn.');
    }
}
