<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\BookingRequest;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\House;
use App\Models\Invoice;
use App\Models\MaintenanceTicket;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CurrentMonthDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDataRefreshTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
        foreach (['admin', 'tenant', 'customer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function admin(): User
    {
        $user = User::factory()->create(['email' => 'admin@demo.com']);
        $user->assignRole('admin');

        return $user;
    }

    private function fixture(bool $demo = true): array
    {
        $user = User::factory()->create();
        if ($demo) {
            $user->update(['email' => 'tenant-refresh-'.$user->id.'@demo.com']);
        }
        $user->assignRole('tenant');
        $tenant = Tenant::create(['user_id' => $user->id, 'cccd' => sprintf('%012d', $user->id)]);
        $house = House::create(['name' => 'Refresh QA', 'address' => 'QA address', 'is_active' => true]);
        $room = Room::create([
            'house_id' => $house->id, 'name' => 'QA-201', 'floor' => 2, 'price' => 2500000,
            'area' => 25, 'max_occupants' => 2, 'status' => 'rented',
        ]);
        $contract = Contract::create([
            'room_id' => $room->id, 'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01', 'end_date' => '2027-01-01',
            'deposit' => 2500000, 'monthly_price' => 2500000, 'occupants' => 1, 'status' => 'active',
        ]);
        foreach (['electricity' => 3500, 'water' => 15000, 'fixed' => 100000] as $type => $price) {
            $service = Service::create(['name' => $type.' QA', 'price' => $price, 'unit' => 'unit', 'type' => $type, 'is_active' => true]);
            $room->services()->attach($service->id, ['is_active' => true]);
        }

        return compact('user', 'tenant', 'house', 'room', 'contract');
    }

    private function invoice(Contract $contract, array $extra = []): Invoice
    {
        return Invoice::create($extra + [
            'contract_id' => $contract->id, 'type' => 'monthly', 'month' => 10, 'year' => 2026,
            'room_fee' => 2500000, 'total' => 2500000, 'paid_amount' => 0, 'debt' => 2500000,
            'due_date' => '2026-10-10', 'status' => 'unpaid',
        ]);
    }

    public function test_refresh_adds_current_month_with_consistent_receipts_and_meter_readings(): void
    {
        $this->admin();
        $fixture = $this->fixture();
        $previous = $this->invoice($fixture['contract']);
        $electricity = $fixture['room']->services()->where('type', 'electricity')->firstOrFail();
        MeterReading::create([
            'room_id' => $fixture['room']->id, 'service_id' => $electricity->id,
            'year' => 2026, 'month' => 10, 'old_value' => 380, 'new_value' => 450,
            'unit_price' => 3500, 'total_amount' => 245000,
        ]);
        $result = app(CurrentMonthDemoSeeder::class)->refresh(CarbonImmutable::now());
        $invoice = $fixture['contract']->invoices()->monthly()->where('month', 11)->firstOrFail();
        $this->assertSame(1, $result['invoices']);
        $this->assertSame(2026, $invoice->year);
        $this->assertSame(450.0, (float) $invoice->electricity_old);
        $this->assertSame((int) $invoice->total, (int) $invoice->payments()->sum('amount'));
        $this->assertSame((int) $invoice->total, (int) $invoice->paid_amount);
        $this->assertSame(0, (int) $invoice->debt);
        $this->assertSame('overdue', $previous->fresh()->status);
        $this->assertSame(2500000, (int) $previous->fresh()->debt);
        $this->assertSame(0, $previous->payments()->count());
        $this->assertSame(2, Expense::count());
        $this->assertSame(1, MaintenanceTicket::count());
        $this->assertSame(2, Announcement::count());
        $this->assertFalse(Payment::where('paid_at', '>', now())->exists());
    }

    public function test_refresh_is_repeatable_without_duplicate_invoices_receipts_or_sample_records(): void
    {
        $this->admin();
        $fixture = $this->fixture();
        Room::create([
            'house_id' => $fixture['house']->id, 'name' => 'QA empty', 'floor' => 1,
            'price' => 2000000, 'max_occupants' => 2, 'area' => 20, 'status' => 'available',
        ]);
        $seeder = app(CurrentMonthDemoSeeder::class);
        $seeder->refresh(CarbonImmutable::now());
        $counts = [Invoice::count(), Payment::count(), MeterReading::count(), Expense::count(), MaintenanceTicket::count(), Announcement::count(), BookingRequest::count()];
        $this->travel(1)->days();
        $result = $seeder->refresh(CarbonImmutable::now());
        $this->assertSame(0, $result['invoices']);
        $this->assertSame($counts, [Invoice::count(), Payment::count(), MeterReading::count(), Expense::count(), MaintenanceTicket::count(), Announcement::count(), BookingRequest::count()]);
        $this->assertSame(1, BookingRequest::count());
    }

    public function test_refresh_preserves_existing_current_month_invoice_and_receipts(): void
    {
        $this->admin();
        $fixture = $this->fixture();
        $invoice = $this->invoice($fixture['contract'], ['month' => 11, 'paid_amount' => 900000, 'debt' => 1600000, 'status' => 'partial', 'due_date' => '2026-11-30']);
        $invoice->payments()->create(['amount' => 900000, 'method' => 'cash', 'paid_at' => now()]);
        $before = $invoice->fresh()->getAttributes();
        app(CurrentMonthDemoSeeder::class)->refresh(CarbonImmutable::now());
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame(900000, (int) $invoice->payments()->sum('amount'));
    }

    public function test_refresh_leaves_non_demo_tenant_data_untouched(): void
    {
        $this->admin();
        $fixture = $this->fixture(false);
        $invoice = $this->invoice($fixture['contract']);
        $before = $invoice->fresh()->getAttributes();
        app(CurrentMonthDemoSeeder::class)->refresh(CarbonImmutable::now());
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $this->assertSame(1, Invoice::count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, MaintenanceTicket::count());
    }

    public function test_refresh_uses_the_correct_month_on_january_31(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31 10:00:00'));
        $this->admin();
        $fixture = $this->fixture();
        app(CurrentMonthDemoSeeder::class)->refresh(CarbonImmutable::now());
        $invoice = $fixture['contract']->invoices()->firstOrFail();
        $this->assertSame(1, $invoice->month);
        $this->assertSame(2026, $invoice->year);
        $this->assertFalse(Payment::where('paid_at', '>', now())->exists());
    }

    public function test_refresh_rejects_production_before_creating_demo_records(): void
    {
        $original = $this->app['env'];
        $this->app->instance('env', 'production');
        try {
            $this->expectException(RuntimeException::class);
            app(CurrentMonthDemoSeeder::class)->refresh(CarbonImmutable::now());
        } finally {
            $this->app->instance('env', $original);
        }
    }

    public function test_dashboard_counts_actual_receipt_dates_instead_of_invoice_billing_month(): void
    {
        $admin = $this->admin();
        $fixture = $this->fixture(false);
        $invoice = $this->invoice($fixture['contract'], ['paid_amount' => 2500000, 'debt' => 0, 'status' => 'paid']);
        $invoice->payments()->create(['amount' => 2500000, 'method' => 'cash', 'paid_at' => '2026-11-05 10:00:00']);
        $deposit = $this->invoice($fixture['contract'], ['type' => 'deposit', 'month' => null, 'year' => null]);
        $deposit->payments()->create(['amount' => 1000000, 'method' => 'transfer', 'paid_at' => '2026-11-06 10:00:00']);
        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $stats = $response->viewData('stats');
        $this->assertSame('11/2026', $stats['period_label']);
        $this->assertSame(2500000.0, $stats['revenue_this_month']);
        $this->assertSame(2500000.0, $stats['revenue_chart_data'][10]);
        $this->assertSame(0.0, $stats['revenue_chart_data'][9]);
        $this->get(route('admin.dashboard', ['period' => '2026-10']))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['revenue_this_month'] === 0.0 && $stats['period_label'] === '10/2026');
    }

    public function test_dashboard_ignores_future_receipts_and_voided_debt(): void
    {
        $admin = $this->admin();
        $fixture = $this->fixture(false);
        $invoice = $this->invoice($fixture['contract'], ['voided_at' => now()]);
        $invoice->payments()->create(['amount' => 2500000, 'method' => 'cash', 'paid_at' => '2026-12-05 10:00:00']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['debt_total'] === 0.0 && array_sum($stats['revenue_chart_data']) === 0.0);
    }

    public function test_dashboard_validates_period_and_invoice_year_filter_keeps_month_context(): void
    {
        $admin = $this->admin();
        $fixture = $this->fixture(false);
        $this->invoice($fixture['contract']);
        $this->invoice($fixture['contract'], ['year' => 2025]);
        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => 'not-a-month']))->assertSessionHasErrors('period');
        $this->get(route('admin.invoices.index', ['month' => 10, 'year' => 2026]))->assertOk()
            ->assertViewHas('invoices', fn ($invoices) => $invoices->total() === 1 && $invoices->first()->year === 2026)
            ->assertSee('Lọc năm hóa đơn');
    }

    public function test_dashboard_overdue_count_and_invoice_link_agree_for_past_due_unpaid_records(): void
    {
        $admin = $this->admin();
        $fixture = $this->fixture(false);
        $invoice = $this->invoice($fixture['contract']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['overdue_invoices'] === 1);
        $this->get(route('admin.invoices.index', ['status' => 'overdue']))->assertOk()
            ->assertViewHas('invoices', fn ($invoices) => $invoices->contains('id', $invoice->id));
    }
}
