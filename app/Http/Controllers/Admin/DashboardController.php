<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\House;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\Invoice;
use App\Models\MaintenanceTicket;
use App\Models\BookingRequest;
use App\Services\FinanceReportService;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request, FinanceReportService $reports)
    {
        $data = $request->validate([
            'period' => ['nullable', 'date_format:Y-m', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
        ]);
        $period = Carbon::createFromFormat('!Y-m', $data['period'] ?? now()->format('Y-m'));
        $currentMonth = $period->month;
        $currentYear = $period->year;

        $roomStats = Room::query()
            ->selectRaw("COUNT(*) AS total_rooms, SUM(CASE WHEN status = 'rented' THEN 1 ELSE 0 END) AS rented_rooms")
            ->first();

        $end = $period->copy()->endOfYear()->min(now());
        $entries = $end->year < $currentYear ? collect() : $reports->entries($period->copy()->startOfYear(), $end, null);
        $monthlyRevenue = $entries->where('kind', 'receipt')->groupBy(
            fn ($entry) => (int) Carbon::parse($entry['date'])->month
        )->map(fn ($entries) => $entries->sum('in'));

        $stats = [
            'total_houses' => House::count(),
            'total_rooms' => (int) ($roomStats->total_rooms ?? 0),
            'rented_rooms' => (int) ($roomStats->rented_rooms ?? 0),
            'total_tenants' => Tenant::count(),
            'revenue_this_month' => (float) $monthlyRevenue->get($currentMonth, 0),
            'debt_total' => (float) Invoice::whereNull('voided_at')->sum('debt'),
            'pending_tickets' => MaintenanceTicket::where('status', 'pending')->count(),
            'overdue_invoices' => Invoice::whereNull('voided_at')->whereDate('due_date', '<', today())->where('debt', '>', 0)->count(),
            'pending_bookings' => BookingRequest::where('status', 'pending')->count(),
        ];
        
        $stats['occupancy_rate'] = $stats['total_rooms'] > 0 
            ? round(($stats['rented_rooms'] / $stats['total_rooms']) * 100) 
            : 0;

        // Dữ liệu biểu đồ doanh thu theo từng tháng của năm hiện tại
        $revenueData = array_map(
            static fn (int $month): float => (float) ($monthlyRevenue->get($month, 0)),
            range(1, 12)
        );
        $stats['revenue_chart_data'] = $revenueData;
        $stats['current_year'] = $currentYear;
        $stats['current_month'] = $currentMonth;
        $stats['period'] = $period->format('Y-m');
        $stats['period_label'] = $period->format('m/Y');

        // Hoạt động gần đây (Recent Activities)
        $recent_invoices = Invoice::query()
                                  ->select(['id', 'contract_id', 'type', 'month', 'year', 'total', 'status', 'created_at'])
                                  ->with([
                                      'contract:id,room_id,tenant_id',
                                      'contract.room:id,name',
                                      'contract.tenant:id,user_id',
                                      'contract.tenant.user:id,name',
                                  ])
                                  ->latest()
                                  ->limit(5)
                                  ->get();
                                  
        $recent_tickets = MaintenanceTicket::query()
                                           ->select(['id', 'contract_id', 'title', 'status', 'created_at'])
                                           ->with([
                                               'contract:id,room_id',
                                               'contract.room:id,name',
                                           ])
                                           ->latest()
                                           ->limit(5)
                                           ->get();

        $branches = House::query()->withCount([
            'rooms',
            'rooms as rented_rooms_count' => fn ($query) => $query->where('status', 'rented'),
            'rooms as available_rooms_count' => fn ($query) => $query->where('status', 'available'),
        ])->orderBy('name')->get(['id', 'name', 'address']);

        return view('dashboard', compact('stats', 'recent_invoices', 'recent_tickets', 'branches'));
    }
}
