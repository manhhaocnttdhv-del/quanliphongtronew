<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractResident;
use App\Services\ContractResidentService;
use App\Services\RentalAccess;
use Illuminate\Http\Request;

class ContractResidentController extends Controller
{
    public function index(Request $request, Contract $contract)
    {
        RentalAccess::authorize($request->user(), $contract);
        $contract->load(['room.house', 'tenant.user']);
        $residents = $contract->residents()->with('changes.actor')->orderByDesc('moved_in_on')->get();

        return view('residents.index', compact('contract', 'residents'));
    }

    public function create(Request $request, Contract $contract)
    {
        RentalAccess::authorize($request->user(), $contract);
        RentalAccess::active($contract);
        $resident = new ContractResident(['moved_in_on' => today()->toDateString()]);

        return view('residents.form', compact('contract', 'resident'));
    }

    public function store(Request $request, Contract $contract, ContractResidentService $service)
    {
        RentalAccess::authorize($request->user(), $contract);
        $data = $request->validate($this->rules());
        $service->save($contract, $request->user(), $data);

        return redirect()->route($this->prefix($request).'.residents.index', $contract)->with('success', 'Đã thêm người ở cùng.');
    }

    public function edit(Request $request, Contract $contract, ContractResident $resident)
    {
        RentalAccess::authorize($request->user(), $contract);
        abort_unless($resident->contract_id === $contract->id, 404);
        RentalAccess::active($contract);

        return view('residents.form', compact('contract', 'resident'));
    }

    public function update(Request $request, Contract $contract, ContractResident $resident, ContractResidentService $service)
    {
        RentalAccess::authorize($request->user(), $contract);
        abort_unless($resident->contract_id === $contract->id, 404);
        $service->save($contract, $request->user(), $request->validate($this->rules()), $resident);

        return redirect()->route($this->prefix($request).'.residents.index', $contract)->with('success', 'Đã cập nhật thông tin và lịch sử lưu trú.');
    }

    private function rules(): array
    {
        return [
            'full_name' => 'required|string|max:150', 'phone' => ['nullable', 'string', 'max:25', 'regex:/^[+0-9 ().-]{8,25}$/'],
            'birthday' => 'nullable|date|before_or_equal:today', 'relationship' => 'nullable|string|max:100',
            'moved_in_on' => 'required|date|before_or_equal:today',
            'moved_out_on' => 'nullable|date|after_or_equal:moved_in_on|before_or_equal:today',
            'notes' => 'nullable|string|max:2000',
        ];
    }

    private function prefix(Request $request): string
    {
        return $request->user()->hasRole('admin') ? 'admin' : 'tenant';
    }
}
