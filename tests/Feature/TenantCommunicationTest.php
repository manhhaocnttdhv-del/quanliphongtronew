<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\BookingRequest;
use App\Models\Contract;
use App\Models\House;
use App\Models\Invoice;
use App\Models\MaintenanceTicket;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AnnouncementPublished;
use App\Notifications\MaintenanceTicketUpdated;
use App\Notifications\NewMaintenanceTicketNotification;
use App\Services\InvoicePaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantCommunicationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'tenant', 'customer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function fixture(string $status = 'active'): array
    {
        $user = $this->user('tenant');
        $tenant = Tenant::create(['user_id' => $user->id, 'cccd' => sprintf('%012d', $user->id)]);
        $house = House::create(['name' => 'Communication QA', 'address' => 'QA address', 'is_active' => true]);
        $room = Room::create([
            'house_id' => $house->id, 'name' => 'QA room', 'floor' => 1,
            'price' => 2500000, 'max_occupants' => 2, 'area' => 25,
            'status' => $status === 'active' ? 'rented' : 'reserved',
        ]);
        $contract = Contract::create([
            'room_id' => $room->id, 'tenant_id' => $tenant->id,
            'start_date' => today(), 'end_date' => today()->addYear(),
            'deposit' => 1000000, 'monthly_price' => 2500000, 'occupants' => 1,
            'status' => $status, 'signed_at' => now(),
        ]);
        $booking = BookingRequest::create([
            'user_id' => $user->id, 'room_id' => $room->id, 'tenant_id' => $tenant->id,
            'contract_id' => $contract->id, 'cccd' => $tenant->cccd, 'phone' => '0900000000',
            'desired_move_in_date' => today(), 'desired_occupants' => 1,
            'desired_lease_months' => 12, 'deposit_amount' => 1000000,
            'status' => 'approved', 'approved_at' => now(),
        ]);

        return compact('user', 'tenant', 'house', 'room', 'contract', 'booking');
    }

    private function bulletin(array $extra = []): array
    {
        return $extra + ['title' => 'Thông báo QA mới', 'content' => 'Nội dung thông báo QA.', 'type' => 'notice', 'publish_now' => '1'];
    }

    private function notice(array $extra = []): Announcement
    {
        return Announcement::create($extra + [
            'title' => 'Thông báo hiển thị QA', 'content' => 'Nội dung QA', 'type' => 'notice', 'published_at' => now(),
        ]);
    }

    public function test_general_publication_reaches_tenants_and_can_be_opened_from_the_bell(): void
    {
        $admin = $this->user('admin');
        $tenant = $this->user('tenant');
        $customer = $this->user('customer');
        $this->actingAs($admin)->post(route('admin.announcements.store'), $this->bulletin())->assertRedirect();
        $notice = Announcement::latest('id')->firstOrFail();
        $this->assertSame(1, $tenant->notifications()->where('type', AnnouncementPublished::class)->count());
        $this->assertSame(0, $customer->notifications()->count());
        $this->assertSame(0, $admin->notifications()->count());
        $notification = $tenant->notifications()->firstOrFail();
        $this->actingAs($tenant)->get(route('notifications.read', $notification->id))
            ->assertRedirect(route('tenant.announcements.show', $notice));
        $this->assertNotNull($notification->fresh()->read_at);
        $this->get(route('tenant.announcements.show', $notice))->assertOk()->assertSee($notice->content);
        $this->get(route('tenant.dashboard'))->assertOk()->assertSee($notice->title);
    }

    public function test_branch_publication_reaches_active_and_pending_tenants_in_that_branch_only(): void
    {
        $active = $this->fixture();
        $pending = $this->fixture('draft');
        $pending['room']->update(['house_id' => $active['house']->id]);
        $other = $this->fixture();
        $expired = $this->fixture('draft');
        $expired['room']->update(['house_id' => $active['house']->id]);
        $expired['booking']->update(['approved_at' => now()->subHours(49)]);
        $this->actingAs($this->user('admin'))->post(route('admin.announcements.store'),
            $this->bulletin(['house_id' => $active['house']->id]))->assertRedirect();
        foreach ([$active, $pending] as $fixture) {
            $this->assertSame(1, $fixture['user']->notifications()->count());
            $this->actingAs($fixture['user'])->get(route('tenant.announcements.index'))->assertOk()->assertSee('Thông báo QA mới');
        }
        foreach ([$other, $expired] as $fixture) {
            $this->assertSame(0, $fixture['user']->notifications()->count());
        }
        $this->actingAs($pending['user'])->get(route('tenant.dashboard'))->assertOk()->assertSee('Thông báo QA mới');
    }

    public function test_drafts_future_publications_and_other_branches_are_hidden_and_inaccessible(): void
    {
        $fixture = $this->fixture();
        $other = $this->fixture();
        $notices = [
            $this->notice(['title' => 'Bản nháp bí mật', 'published_at' => null]),
            $this->notice(['title' => 'Bản tin tương lai', 'published_at' => now()->addDay()]),
            $this->notice(['title' => 'Bản tin nhà khác', 'house_id' => $other['house']->id]),
        ];
        $this->actingAs($fixture['user']);
        foreach ($notices as $notice) {
            $this->get(route('tenant.dashboard'))->assertOk()->assertDontSee($notice->title);
            $this->get(route('tenant.announcements.index'))->assertOk()->assertDontSee($notice->title);
            $this->get(route('tenant.announcements.show', $notice))->assertNotFound();
        }
    }

    public function test_draft_publication_is_delivered_once_and_edit_keeps_read_status(): void
    {
        $fixture = $this->fixture();
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.announcements.store'), $this->bulletin(['publish_now' => '0']))->assertRedirect();
        $notice = Announcement::latest('id')->firstOrFail();
        $this->assertSame(0, $fixture['user']->notifications()->count());
        $this->put(route('admin.announcements.update', $notice), $this->bulletin())->assertRedirect();
        $notification = $fixture['user']->notifications()->firstOrFail();
        $notification->markAsRead();
        $this->put(route('admin.announcements.update', $notice), $this->bulletin(['title' => 'Đã sửa nội dung']))->assertRedirect();
        $this->assertSame(1, $fixture['user']->notifications()->count());
        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame('Đã sửa nội dung', $notification->fresh()->data['title']);
    }

    public function test_changing_audience_and_withdrawing_remove_stale_notifications(): void
    {
        $a = $this->fixture();
        $b = $this->fixture();
        $this->actingAs($this->user('admin'))->post(route('admin.announcements.store'),
            $this->bulletin(['house_id' => $a['house']->id]))->assertRedirect();
        $notice = Announcement::latest('id')->firstOrFail();
        $this->put(route('admin.announcements.update', $notice), $this->bulletin(['house_id' => $b['house']->id]))->assertRedirect();
        $this->assertSame(0, $a['user']->notifications()->count());
        $this->assertSame(1, $b['user']->notifications()->count());
        $this->put(route('admin.announcements.update', $notice), $this->bulletin(['withdraw' => '1']))->assertRedirect();
        $this->assertSame(0, $b['user']->notifications()->count());
        $this->actingAs($b['user'])->get(route('tenant.announcements.show', $notice))->assertNotFound();
    }

    public function test_deleting_a_published_announcement_removes_its_notification(): void
    {
        $fixture = $this->fixture();
        $this->actingAs($this->user('admin'))->post(route('admin.announcements.store'), $this->bulletin())->assertRedirect();
        $notice = Announcement::latest('id')->firstOrFail();
        $this->delete(route('admin.announcements.destroy', $notice))->assertRedirect();
        $this->assertSame(0, $fixture['user']->notifications()->count());
    }

    public function test_pinned_bulletin_precedes_newer_notices(): void
    {
        $fixture = $this->fixture();
        $pinned = $this->notice(['title' => 'Ghim cũ', 'is_pinned' => true, 'published_at' => now()->subDay()]);
        $new = $this->notice(['title' => 'Mới hơn']);
        $this->actingAs($fixture['user'])->get(route('tenant.announcements.index'))->assertOk()
            ->assertSeeInOrder([$pinned->title, $new->title]);
    }

    public function test_tenant_cannot_publish_or_read_another_users_notification(): void
    {
        $fixture = $this->fixture();
        $other = $this->fixture();
        $this->actingAs($this->user('admin'))->post(route('admin.announcements.store'), $this->bulletin())->assertRedirect();
        $notification = $other['user']->notifications()->firstOrFail();
        $this->actingAs($fixture['user'])->get(route('notifications.read', $notification->id))->assertNotFound();
        $this->post(route('admin.announcements.store'), $this->bulletin())->assertForbidden();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_active_tenant_submits_a_room_fault_and_admin_receives_the_correct_ticket(): void
    {
        Storage::fake('public');
        $fixture = $this->fixture();
        $other = $this->fixture();
        $admin = $this->user('admin');
        $this->actingAs($fixture['user'])->get(route('tenant.maintenance-tickets.index'))->assertOk()->assertSee('Tạo báo cáo');
        $this->get(route('tenant.maintenance-tickets.create'))->assertOk();
        $this->post(route('tenant.maintenance-tickets.store'), [
            'title' => 'Vòi nước bị rò', 'description' => 'Rò ở đầu vòi nhà tắm', 'priority' => 'high',
            'contract_id' => $other['contract']->id, 'image' => UploadedFile::fake()->image('leak.jpg'),
        ])->assertRedirect(route('tenant.maintenance-tickets.index'));
        $ticket = MaintenanceTicket::latest('id')->firstOrFail();
        $this->assertSame($fixture['contract']->id, $ticket->contract_id);
        $this->assertSame('pending', $ticket->status);
        Storage::disk('public')->assertExists($ticket->image_path);
        $this->assertSame(1, $ticket->updates()->count());
        $notification = $admin->notifications()->where('type', NewMaintenanceTicketNotification::class)->firstOrFail();
        $this->assertSame(route('admin.maintenance-tickets.show', $ticket), $notification->data['url']);
    }

    public function test_pending_tenant_sees_create_control_and_resume_link_but_cannot_report_for_an_inactive_contract(): void
    {
        $fixture = $this->fixture('draft');
        $this->actingAs($fixture['user'])->get(route('tenant.maintenance-tickets.index'))->assertOk()
            ->assertSee('Tạo báo cáo')->assertSee('disabled', false)->assertSee('Tiếp tục thủ tục thuê');
        $this->post(route('tenant.maintenance-tickets.store'), ['title' => 'Test', 'priority' => 'low'])->assertRedirect();
        $this->assertSame(0, MaintenanceTicket::count());
    }

    public function test_admin_progress_and_response_notify_only_the_owner_and_preserve_history(): void
    {
        $fixture = $this->fixture();
        $other = $this->fixture();
        $admin = $this->user('admin');
        $this->actingAs($fixture['user'])->post(route('tenant.maintenance-tickets.store'), ['title' => 'Ổ điện hỏng', 'priority' => 'high']);
        $ticket = MaintenanceTicket::latest('id')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.maintenance-tickets.update', $ticket), [
            'status' => 'in_progress', 'admin_response' => 'Thợ sẽ đến lúc 15h.',
        ])->assertRedirect();
        $this->assertSame(2, $ticket->updates()->count());
        $this->assertSame($admin->id, $ticket->updates()->first()->actor_user_id);
        $this->assertSame(1, $fixture['user']->notifications()->where('type', MaintenanceTicketUpdated::class)->count());
        $this->assertSame(0, $other['user']->notifications()->count());
        $this->put(route('admin.maintenance-tickets.update', $ticket), [
            'status' => 'in_progress', 'admin_response' => 'Thợ sẽ đến lúc 15h.',
        ])->assertRedirect();
        $this->assertSame(2, $ticket->updates()->count());
        $this->assertSame(1, $fixture['user']->notifications()->count());
        $this->put(route('admin.maintenance-tickets.update', $ticket), [
            'status' => 'in_progress', 'admin_response' => 'Đã có thợ tại phòng.',
        ])->assertRedirect();
        $this->assertSame(3, $ticket->updates()->count());
        $this->actingAs($fixture['user'])->get(route('tenant.maintenance-tickets.show', $ticket))->assertOk()
            ->assertSee('Lịch sử xử lý')->assertSee('Thợ sẽ đến lúc 15h.')->assertSee('Đã có thợ tại phòng.');
    }

    public function test_completion_and_reopening_keep_resolved_time_consistent(): void
    {
        $fixture = $this->fixture();
        $ticket = MaintenanceTicket::create(['contract_id' => $fixture['contract']->id, 'title' => 'Đèn hỏng']);
        $this->actingAs($this->user('admin'))->put(route('admin.maintenance-tickets.update', $ticket),
            ['status' => 'done', 'admin_response' => 'Đã thay đèn'])->assertRedirect();
        $resolvedAt = $ticket->fresh()->resolved_at;
        $this->assertNotNull($resolvedAt);
        $this->travel(1)->hours();
        $this->put(route('admin.maintenance-tickets.update', $ticket), ['status' => 'done'])->assertRedirect();
        $this->assertTrue($resolvedAt->eq($ticket->fresh()->resolved_at));
        $this->assertSame('Đã thay đèn', $ticket->fresh()->admin_response);
        $this->put(route('admin.maintenance-tickets.update', $ticket), ['status' => 'in_progress'])->assertRedirect();
        $this->assertNull($ticket->fresh()->resolved_at);
    }

    public function test_tenant_can_cancel_only_their_pending_fault_report(): void
    {
        $fixture = $this->fixture();
        $other = $this->fixture();
        $ticket = MaintenanceTicket::create(['contract_id' => $fixture['contract']->id, 'title' => 'Khoá hỏng']);
        $this->actingAs($other['user'])->get(route('tenant.maintenance-tickets.show', $ticket))->assertForbidden();
        $this->put(route('tenant.maintenance-tickets.update', $ticket))->assertForbidden();
        $this->actingAs($fixture['user'])->put(route('tenant.maintenance-tickets.update', $ticket), ['status' => 'done'])->assertRedirect();
        $this->assertSame('cancelled', $ticket->fresh()->status);
        $this->assertSame(1, $ticket->updates()->count());
        $ticket->update(['status' => 'in_progress']);
        $this->put(route('tenant.maintenance-tickets.update', $ticket))->assertSessionHasErrors('status');
        $this->assertSame('in_progress', $ticket->fresh()->status);
    }

    private function confirmedDeposit(array $fixture): Invoice
    {
        $invoice = Invoice::create([
            'contract_id' => $fixture['contract']->id, 'type' => 'deposit',
            'room_fee' => 0, 'total' => 1000000, 'paid_amount' => 1000000,
            'debt' => 0, 'due_date' => today()->addDay(), 'status' => 'paid',
        ]);
        $invoice->payments()->create([
            'amount' => 1000000, 'method' => 'transfer', 'reference_code' => 'QA-RECOVER-'.$invoice->id,
            'gateway_reference' => 'payos:QA-RECOVER-'.$invoice->id, 'requires_review' => false,
            'paid_at' => now(), 'received_by' => 'PayOS',
        ]);

        return $invoice;
    }

    public function test_confirmed_legacy_deposit_recovers_on_dashboard_and_unlocks_fault_reporting_once(): void
    {
        $fixture = $this->fixture('draft');
        $invoice = $this->confirmedDeposit($fixture);
        $this->actingAs($fixture['user'])->get(route('tenant.dashboard'))->assertOk()->assertViewHas('contract', fn ($contract) => $contract->id === $fixture['contract']->id);
        $this->assertSame('active', $fixture['contract']->fresh()->status);
        $this->assertSame('rented', $fixture['room']->fresh()->status);
        $this->assertNotNull($fixture['booking']->fresh()->deposit_paid_at);
        $this->get(route('tenant.maintenance-tickets.create'))->assertOk();
        $this->get(route('tenant.dashboard'))->assertOk()->assertDontSee('Tiếp tục thủ tục thuê');
        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame(1, $fixture['booking']->audits()->where('event', 'deposit_paid')->count());
    }

    public function test_admin_contract_page_recovers_a_confirmed_deposit(): void
    {
        $fixture = $this->fixture('draft');
        $this->confirmedDeposit($fixture);
        $this->actingAs($this->user('admin'))->get(route('admin.contracts.show', $fixture['contract']))->assertOk()
            ->assertSee('Đang hiệu lực')->assertSee('Đã hoàn tất thủ tục thuê');
        $this->assertSame('active', $fixture['contract']->fresh()->status);
    }

    public function test_duplicate_verified_receipt_repairs_state_without_recording_money_again(): void
    {
        $fixture = $this->fixture('draft');
        $invoice = $this->confirmedDeposit($fixture);
        app(InvoicePaymentService::class)->record($invoice, 1000000, 'QA-RECOVER-'.$invoice->id);
        app(InvoicePaymentService::class)->record($invoice, 1000000, 'QA-RECOVER-'.$invoice->id);
        $this->assertSame('active', $fixture['contract']->fresh()->status);
        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame(1000000, (int) $invoice->fresh()->paid_amount);
        $this->assertSame(1, $fixture['booking']->audits()->where('event', 'deposit_paid')->count());
    }

    public static function unsafeDeposits(): array
    {
        return array_map(fn ($value) => [$value], [
            'no_receipt', 'partial', 'refunded', 'review', 'expired',
            'unsigned', 'cancelled', 'competing', 'voided', 'overpaid', 'manual_reference',
        ]);
    }

    /** @dataProvider unsafeDeposits */
    public function test_unsafe_or_unconfirmed_deposit_cannot_activate_a_contract(string $case): void
    {
        $fixture = $this->fixture('draft');
        $invoice = $this->confirmedDeposit($fixture);
        match ($case) {
            'no_receipt' => $invoice->payments()->delete(),
            'partial' => $invoice->update(['paid_amount' => 500000, 'debt' => 500000, 'status' => 'partial']),
            'refunded' => $invoice->update(['refunded_amount' => 1000000]),
            'review' => $invoice->payments()->update(['requires_review' => true]),
            'expired' => $fixture['booking']->update(['approved_at' => now()->subHours(49)]),
            'unsigned' => $fixture['contract']->update(['signed_at' => null]),
            'cancelled' => $fixture['booking']->update(['status' => 'cancelled']),
            'competing' => $fixture['contract']->replicate()->fill(['status' => 'active'])->save(),
            'voided' => $invoice->update(['voided_at' => now()]),
            'overpaid' => $invoice->update(['paid_amount' => 1200000]),
            'manual_reference' => $invoice->payments()->update(['gateway_reference' => null]),
        };
        $this->actingAs($fixture['user'])->get(route('tenant.dashboard'))->assertOk();
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
        $this->assertSame(0, $fixture['booking']->audits()->where('event', 'deposit_paid')->count());
    }

    public function test_draft_and_cancelled_contract_badges_are_not_shown_as_terminated(): void
    {
        $fixture = $this->fixture('draft');
        $this->actingAs($this->user('admin'))->get(route('admin.contracts.show', $fixture['contract']))->assertOk()
            ->assertSee('Chờ hoàn tất thủ tục')->assertDontSee('Đã thanh lý');
        $fixture['contract']->update(['status' => 'cancelled']);
        $this->get(route('admin.contracts.show', $fixture['contract']))->assertOk()->assertSee('Đã hủy')->assertDontSee('Đã thanh lý');
    }
}
