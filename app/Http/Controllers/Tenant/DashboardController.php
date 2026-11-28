<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Announcement;
use App\Models\BookingRequest;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        
        // Lấy thông tin hợp đồng hiện hành của người thuê
        $contract = Contract::whereHas('tenant', function($q) use ($user) {
            $q->where('user_id', $user->id);
        })->where('status', 'active')->with(['room.house'])->first();

        $pendingBooking = BookingRequest::where('user_id', $user->id)
            ->where('status', 'approved')
            ->where('approved_at', '>=', now()->subHours(48))
            ->whereHas('contract', fn ($query) => $query->where('status', 'draft'))
            ->with(['room.house', 'contract', 'tenant'])->latest('approved_at')->first();

        $invoices = [];
        $unpaidAmount = 0;
        
        if ($contract) {
            $invoices = Invoice::where('contract_id', $contract->id)
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();
                
            $unpaidAmount = Invoice::where('contract_id', $contract->id)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->sum('debt');
        }

        // Lấy thông báo chung
        $announcements = Announcement::visibleTo($user)->with('house')
            ->orderByDesc('is_pinned')->orderByDesc('published_at')->take(5)->get();

        return view('tenant.dashboard', compact('contract', 'pendingBooking', 'invoices', 'unpaidAmount', 'announcements'));
    }
}
