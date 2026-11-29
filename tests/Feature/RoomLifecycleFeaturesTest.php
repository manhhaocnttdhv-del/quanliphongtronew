<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\ContractRenewal;
use App\Models\ContractResident;
use App\Models\House;
use App\Models\Invoice;
use App\Models\MaintenanceTicket;
use App\Models\Room;
use App\Models\RoomEquipment;
use App\Models\RoomHandover;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ContractRenewalService;
use App\Services\ContractResidentService;
use App\Services\ContractSettlementService;
use App\Services\InvoiceCalculationService;
use App\Services\RoomEquipmentService;
use App\Services\RoomHandoverService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoomLifecycleFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private Contract $contract;

    private RoomEquipment $equipment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00'));
        Notification::fake();
        Storage::fake('private');
        foreach (['admin', 'tenant', 'customer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->admin = $this->user('admin');
        $this->owner = $this->user('tenant');
        $this->contract = $this->contractFor($this->owner);
        $this->equipment = app(RoomEquipmentService::class)->save($this->contract->room, $this->admin, $this->equipmentInput());
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function contractFor(User $user): Contract
    {
        $tenant = Tenant::create(['user_id' => $user->id]);
        $house = House::create(['name' => 'Chi nhánh '.$tenant->id, 'address' => 'Địa chỉ kiểm thử', 'is_active' => true]);
        $room = Room::create(['house_id' => $house->id, 'name' => 'P'.$tenant->id, 'price' => 3000000, 'area' => 25, 'max_occupants' => 2, 'status' => 'rented']);

        return Contract::create([
            'tenant_id' => $tenant->id, 'room_id' => $room->id, 'start_date' => '2026-10-01', 'end_date' => '2026-12-31',
            'deposit' => 1000000, 'monthly_price' => 3000000, 'occupants' => 1, 'status' => 'active',
        ]);
    }

    private function equipmentInput(array $overrides = []): array
    {
        return $overrides + [
            'asset_code' => 'AC-001', 'name' => 'Điều hòa', 'quantity' => 1, 'condition' => 'good',
            'purchased_on' => '2026-01-01', 'warranty_until' => '2027-01-01', 'notes' => null,
        ];
    }

    private function residentInput(array $overrides = []): array
    {
        return $overrides + ['full_name' => 'Nguyễn Văn Bình', 'phone' => '0901234567', 'moved_in_on' => '2026-10-02', 'moved_out_on' => null];
    }

    private function handoverInput(array $overrides = []): array
    {
        return $overrides + [
            'kind' => 'checkin', 'handover_on' => '2026-11-28', 'electricity_value' => 120, 'water_value' => 20,
            'notes' => 'Phòng sạch, đã giao đủ hai chìa khóa.',
            'items' => [['equipment_id' => $this->equipment->id, 'quantity' => 1, 'condition' => 'good', 'note' => 'Đã chạy thử']],
        ];
    }

    private function draft(array $overrides = []): RoomHandover
    {
        return app(RoomHandoverService::class)->saveDraft($this->contract, $this->admin, $this->handoverInput($overrides));
    }

    private function publish(RoomHandover $handover): RoomHandover
    {
        app(RoomHandoverService::class)->submit($handover, $this->admin, $handover->revision);

        return $handover->refresh();
    }

    private function complete(RoomHandover $handover): RoomHandover
    {
        $this->publish($handover);
        app(RoomHandoverService::class)->respond($handover, $this->owner, ['decision' => 'confirm', 'digest' => $handover->digest]);

        return $handover->refresh();
    }

    private function renewal(): ContractRenewal
    {
        return app(ContractRenewalService::class)->request($this->contract, $this->owner, ['requested_end_date' => '2027-06-30']);
    }

    private function offer(ContractRenewal $renewal): void
    {
        app(ContractRenewalService::class)->review($renewal, $this->admin, [
            'decision' => 'offer', 'new_end_date' => '2027-06-30', 'new_monthly_price' => 3500000, 'admin_note' => 'Giữ tiền cọc cũ.',
        ]);
        $renewal->refresh();
    }

    private function settlementInput(array $overrides = []): array
    {
        return $overrides + [
            'checkout_date' => '2026-11-28', 'electricity_old' => 0, 'electricity_new' => 120,
            'water_old' => 0, 'water_new' => 20, 'damage_fee' => 0, 'other_fee' => 0,
            'deposit_held' => 1000000, 'handover_notes' => 'Đã kiểm kê phòng và giao đủ chìa khóa.',
        ];
    }

    public function test_equipment_changes_are_audited_and_repeated_save_does_not_duplicate_history(): void
    {
        $this->actingAs($this->admin)->put(route('admin.equipment.update', $this->equipment), $this->equipmentInput())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->equipment->events()->count());
        $this->put(route('admin.equipment.update', $this->equipment), $this->equipmentInput(['condition' => 'repairing', 'notes' => 'Thay tụ điện']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $event = $this->equipment->events()->first();
        $this->assertSame('good', $event->before['condition']);
        $this->assertSame('repairing', $event->after['condition']);
        $this->assertSame($this->admin->id, $event->actor_user_id);
    }

    public function test_equipment_validates_quantity_warranty_unique_code_and_fixed_room(): void
    {
        $this->actingAs($this->admin)->post(route('admin.equipment.store'), $this->equipmentInput([
            'room_id' => $this->contract->room_id, 'quantity' => 0, 'warranty_until' => '2025-01-01',
        ]))->assertSessionHasErrors(['quantity', 'warranty_until', 'asset_code']);
        $this->put(route('admin.equipment.update', $this->equipment), $this->equipmentInput(['room_id' => $this->contract->room_id]))
            ->assertSessionHasErrors('room_id');
        $this->delete(route('admin.equipment.show', $this->equipment))->assertStatus(405);
    }

    public function test_only_admin_mutates_equipment_and_tenant_sees_only_current_room(): void
    {
        $stranger = $this->user('tenant');
        $other = $this->contractFor($stranger);
        $foreign = app(RoomEquipmentService::class)->save($other->room, $this->admin, $this->equipmentInput(['asset_code' => 'FOREIGN-AC', 'name' => 'Thiết bị riêng']));
        $this->actingAs($this->owner)->get(route('tenant.equipment.index'))->assertOk()->assertSee('AC-001')->assertDontSee('FOREIGN-AC');
        $this->get(route('tenant.equipment.show', $foreign))->assertForbidden();
        $this->post(route('admin.equipment.store'), $this->equipmentInput(['room_id' => $this->contract->room_id]))->assertForbidden();
        $this->equipment->update(['condition' => 'retired']);
        $this->get(route('tenant.equipment.show', $this->equipment))->assertForbidden();
    }

    public function test_maintenance_is_linked_to_equipment_and_repair_history(): void
    {
        $this->actingAs($this->owner)->get(route('tenant.maintenance-tickets.create', [
            'contract_id' => $this->contract->id, 'equipment_id' => $this->equipment->id,
        ]))->assertOk()->assertSee('AC-001');
        $this->post(route('tenant.maintenance-tickets.store'), [
            'contract_id' => $this->contract->id, 'title' => 'Điều hòa không lạnh',
            'priority' => 'medium', 'room_equipment_id' => $this->equipment->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $ticket = MaintenanceTicket::sole();
        $this->assertSame($this->equipment->id, $ticket->room_equipment_id);
        $this->actingAs($this->admin)->put(route('admin.maintenance-tickets.update', $ticket), [
            'status' => 'done', 'admin_response' => 'Đã vệ sinh và nạp gas.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->equipment->events()->where('action', 'repair_update')->count());
        $this->get(route('admin.equipment.show', $this->equipment))->assertOk()->assertSee('Đã vệ sinh và nạp gas.');
    }

    public function test_maintenance_rejects_foreign_or_retired_equipment(): void
    {
        $other = $this->contractFor($this->user('tenant'));
        $foreign = app(RoomEquipmentService::class)->save($other->room, $this->admin, $this->equipmentInput(['asset_code' => 'FOREIGN']));
        $input = ['title' => 'Lỗi điều hòa', 'priority' => 'low', 'contract_id' => $this->contract->id];
        $this->actingAs($this->owner)->post(route('tenant.maintenance-tickets.store'), $input + ['room_equipment_id' => $foreign->id])->assertSessionHasErrors('room_equipment_id');
        $this->equipment->update(['condition' => 'retired']);
        $this->post(route('tenant.maintenance-tickets.store'), $input + ['room_equipment_id' => $this->equipment->id])->assertSessionHasErrors('room_equipment_id');
        $this->assertDatabaseCount('maintenance_tickets', 0);
    }

    public function test_resident_owner_can_add_depart_and_retain_history(): void
    {
        $this->actingAs($this->owner)->post(route('tenant.residents.store', $this->contract), $this->residentInput())->assertRedirect()->assertSessionHasNoErrors();
        $resident = ContractResident::sole();
        $this->assertSame(2, $this->contract->refresh()->occupants);
        $this->put(route('tenant.residents.update', [$this->contract, $resident]), $this->residentInput(['moved_out_on' => '2026-11-28']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->contract->refresh()->occupants);
        $this->assertSame(2, $resident->changes()->count());
        $this->get(route('tenant.residents.index', $this->contract))->assertOk()->assertSee('Nguyễn Văn Bình')->assertSee('28/11/2026');
    }

    public function test_residents_enforce_historical_capacity_even_when_nobody_is_present_today(): void
    {
        app(ContractResidentService::class)->save($this->contract, $this->admin, $this->residentInput(['moved_out_on' => '2026-11-10']));
        $this->actingAs($this->owner)->post(route('tenant.residents.store', $this->contract), $this->residentInput([
            'full_name' => 'Người chồng lấn', 'moved_in_on' => '2026-10-10', 'moved_out_on' => '2026-11-01',
        ]))->assertSessionHasErrors('full_name');
        $this->post(route('tenant.residents.store', $this->contract), $this->residentInput([
            'full_name' => 'Người kế tiếp', 'moved_in_on' => '2026-11-10',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contract_residents', 2);
    }

    public function test_residents_reject_cross_contract_edits_future_dates_and_inactive_contracts(): void
    {
        $resident = app(ContractResidentService::class)->save($this->contract, $this->admin, $this->residentInput());
        $stranger = $this->user('tenant');
        $other = $this->contractFor($stranger);
        $this->actingAs($stranger)->get(route('tenant.residents.index', $this->contract))->assertForbidden();
        $this->put(route('tenant.residents.update', [$other, $resident]), $this->residentInput())->assertNotFound();
        $this->actingAs($this->owner)->post(route('tenant.residents.store', $this->contract), $this->residentInput(['moved_in_on' => '2026-12-01']))->assertSessionHasErrors('moved_in_on');
        $this->contract->update(['status' => 'terminated']);
        $this->put(route('tenant.residents.update', [$this->contract, $resident]), $this->residentInput())->assertSessionHasErrors('contract');
    }

    public function test_residents_cannot_be_registered_before_contract_start(): void
    {
        $this->actingAs($this->owner)->post(route('tenant.residents.store', $this->contract), $this->residentInput(['moved_in_on' => '2026-09-30']))->assertSessionHasErrors('moved_in_on');
    }

    public function test_draft_handovers_and_photos_are_private_until_admin_submits(): void
    {
        $handover = $this->draft(['photos' => [UploadedFile::fake()->image('nhan-phong.jpg')]]);
        $photo = $handover->photos()->sole();
        Storage::disk('private')->assertExists($photo->path);
        $this->actingAs($this->owner)->get(route('tenant.handovers.show', $handover))->assertNotFound();
        $this->get(route('tenant.handovers.pdf', $handover))->assertNotFound();
        $this->get(route('handovers.photo', [$handover, $photo]))->assertNotFound();
        $this->get(route('tenant.handovers.index'))->assertOk()->assertDontSee('Biên bản #'.$handover->id);
        $this->actingAs($this->admin)->get(route('admin.handovers.show', $handover))->assertOk();
        $this->get(route('admin.handovers.edit', $handover))->assertOk();
        $this->publish($handover);
        $this->actingAs($this->owner)->get(route('handovers.photo', [$handover, $photo]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->user('tenant'))->get(route('handovers.photo', [$handover, $photo]))->assertForbidden();
    }

    public function test_handover_requires_exact_room_inventory_and_valid_photos(): void
    {
        $this->actingAs($this->admin)->post(route('admin.handovers.store', $this->contract), $this->handoverInput(['items' => []]))->assertSessionHasErrors('items');
        $this->post(route('admin.handovers.store', $this->contract), $this->handoverInput(['photos' => [UploadedFile::fake()->create('script.php', 10)]]))->assertSessionHasErrors('photos.0');
        $this->assertDatabaseCount('room_handovers', 0);
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_future_contract_checkin_can_be_planned_edited_and_confirmed_before_handover_day(): void
    {
        $this->contract->update(['start_date' => '2026-12-01']);
        $this->actingAs($this->admin)->get(route('admin.handovers.create', $this->contract))
            ->assertOk()->assertSee('min="2026-12-01"', false)->assertSee('max="2026-12-31"', false)
            ->assertSee('value="2026-12-01"', false)->assertSee('Có thể lập nháp và xác nhận gửi trước ngày nhận phòng dự kiến.');
        $this->post(route('admin.handovers.store', $this->contract), $this->handoverInput(['handover_on' => '2026-12-01']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $handover = RoomHandover::sole();
        $this->put(route('admin.handovers.update', $handover), $this->handoverInput([
            'handover_on' => '2026-12-02', 'revision' => $handover->revision,
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $handover->refresh();
        $response = $this->get(route('admin.handovers.show', $handover))->assertOk()
            ->assertSee('Ngày nhận phòng dự kiến 02/12/2026. Có thể xác nhận và gửi trước ngày này.');
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $submitForm = '//form[@action="'.route('admin.handovers.submit', $handover).'"]';
        $this->assertSame(1, $xpath->query($submitForm.'//button[not(@disabled)]')->length);
        $this->assertSame(1, $xpath->query($submitForm.'//input[@name="confirmed" and not(@disabled)]')->length);
        $this->post(route('admin.handovers.submit', $handover), ['revision' => $handover->revision])
            ->assertSessionHasErrors('confirmed');
        $this->assertSame('draft', $handover->refresh()->status);
        Notification::assertNothingSent();
        $this->actingAs($this->owner)->get(route('tenant.handovers.show', $handover))->assertNotFound();

        $this->actingAs($this->admin);
        $this->post(route('admin.handovers.submit', $handover), ['revision' => $handover->revision, 'confirmed' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('awaiting_tenant', $handover->refresh()->status);
        $this->assertSame('2026-12-02', $handover->handover_on->toDateString());
        $this->assertSame('2026-11-28', $handover->admin_confirmed_at->toDateString());
        $this->assertNull($handover->tenant_confirmed_at);
        Notification::assertSentTo($this->owner, \App\Notifications\RentalWorkflowNotification::class);
        $this->actingAs($this->owner)->get(route('tenant.handovers.show', $handover))->assertOk();
        $this->post(route('tenant.handovers.respond', $handover), [
            'decision' => 'confirm', 'digest' => $handover->digest, 'confirmed' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('completed', $handover->refresh()->status);
        $this->assertSame('2026-11-28', $handover->tenant_confirmed_at->toDateString());
        $this->assertSame('2026-12-02', $handover->handover_on->toDateString());
    }

    public function test_checkin_dates_must_remain_within_the_contract_period(): void
    {
        $this->contract->update(['start_date' => '2026-12-01']);
        foreach (['2026-11-30', '2027-01-01'] as $date) {
            $this->actingAs($this->admin)->post(route('admin.handovers.store', $this->contract), $this->handoverInput([
                'handover_on' => $date,
            ]))->assertSessionHasErrors('handover_on');
        }
        $this->assertDatabaseCount('room_handovers', 0);
    }

    public function test_checkout_still_rejects_future_dates_including_when_kind_is_changed_on_edit(): void
    {
        $this->actingAs($this->admin)->post(route('admin.handovers.store', $this->contract), $this->handoverInput([
            'kind' => 'checkout', 'handover_on' => '2026-12-01',
        ]))->assertSessionHasErrors('handover_on');
        $handover = $this->draft(['kind' => 'checkout']);
        $this->put(route('admin.handovers.update', $handover), $this->handoverInput([
            'kind' => 'checkin', 'handover_on' => '2026-12-01', 'revision' => 1,
        ]))->assertSessionHasErrors('handover_on');
        $this->assertSame('2026-11-28', $handover->refresh()->handover_on->toDateString());
        $this->assertSame('checkout', $handover->kind);
    }

    public function test_future_contract_checkout_form_explains_why_it_cannot_be_saved(): void
    {
        $this->contract->update(['start_date' => '2026-12-01']);
        $this->actingAs($this->admin)->get(route('admin.handovers.create', [$this->contract, 'kind' => 'checkout']))
            ->assertOk()->assertSee('Chưa thể lập biên bản trả phòng trước ngày bắt đầu thuê.')
            ->assertSee('disabled', false);
    }

    public function test_checkout_cannot_be_confirmed_before_its_date_even_if_saved_previously(): void
    {
        $handover = $this->draft(['kind' => 'checkout']);
        $handover->update(['handover_on' => '2026-12-01']);
        $this->actingAs($this->admin)->post(route('admin.handovers.submit', $handover), [
            'revision' => $handover->revision, 'confirmed' => 1,
        ])->assertSessionHasErrors('handover_on');
        $this->assertSame('draft', $handover->refresh()->status);
        $this->assertNull($handover->admin_confirmed_at);
        Notification::assertNothingSent();
    }

    public function test_changed_contract_dates_prevent_sending_an_old_checkin_draft(): void
    {
        $handover = $this->draft();
        $this->contract->update(['start_date' => '2026-12-01']);
        $this->actingAs($this->admin)->post(route('admin.handovers.submit', $handover), ['revision' => 1, 'confirmed' => 1])
            ->assertSessionHasErrors('handover');
        $this->assertSame('draft', $handover->refresh()->status);
        Notification::assertNothingSent();
    }

    public function test_handover_rejects_stale_inventory_and_stale_revision(): void
    {
        $handover = $this->draft();
        $this->equipment->update(['quantity' => 2]);
        $this->actingAs($this->admin)->post(route('admin.handovers.submit', $handover), ['revision' => 1, 'confirmed' => 1])->assertSessionHasErrors('items');
        $this->put(route('admin.handovers.update', $handover), $this->handoverInput(['revision' => 1]))->assertSessionHasNoErrors();
        $this->post(route('admin.handovers.submit', $handover), ['revision' => 1, 'confirmed' => 1])->assertSessionHasErrors('handover');
        $this->assertSame('draft', $handover->refresh()->status);
    }

    public function test_handover_cannot_be_published_after_contract_is_cancelled(): void
    {
        $handover = $this->draft();
        $this->contract->update(['status' => 'cancelled']);
        $this->actingAs($this->admin)->post(route('admin.handovers.submit', $handover), ['revision' => 1, 'confirmed' => 1])->assertSessionHasErrors('handover');
    }

    public function test_handover_two_party_confirmation_is_immutable_and_idempotent(): void
    {
        $handover = $this->publish($this->draft());
        $this->actingAs($this->admin)->put(route('admin.handovers.update', $handover), $this->handoverInput(['revision' => 1]))->assertSessionHasErrors('handover');
        $this->actingAs($this->owner)->post(route('tenant.handovers.respond', $handover), ['decision' => 'confirm', 'digest' => $handover->digest])->assertSessionHasErrors('confirmed');
        $data = ['decision' => 'confirm', 'digest' => $handover->digest, 'confirmed' => 1];
        $this->post(route('tenant.handovers.respond', $handover), $data)->assertRedirect()->assertSessionHasNoErrors();
        $confirmedAt = $handover->refresh()->tenant_confirmed_at->toDateTimeString();
        $this->post(route('tenant.handovers.respond', $handover), $data)->assertSessionHasNoErrors();
        $this->assertSame($confirmedAt, $handover->refresh()->tenant_confirmed_at->toDateTimeString());
        $this->assertSame('completed', $handover->status);
        $this->assertSame($this->admin->id, $handover->admin_confirmed_by);
        $this->assertSame($this->owner->id, $handover->tenant_confirmed_by);
        $this->actingAs($this->admin)->post(route('admin.handovers.cancel', $handover), ['reason' => 'Không được huỷ biên bản đã chốt'])->assertSessionHasErrors('handover');
    }

    public function test_handover_dispute_needs_no_confirmation_checkbox_and_can_be_reissued(): void
    {
        $handover = $this->publish($this->draft());
        $this->actingAs($this->owner)->post(route('tenant.handovers.respond', $handover), [
            'decision' => 'dispute', 'digest' => $handover->digest, 'tenant_response' => 'Điều hòa chưa chạy được.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('disputed', $handover->refresh()->status);
        $replacement = $this->draft();
        $this->assertSame($handover->id, $replacement->supersedes_id);
        $this->assertNull($handover->tenant_confirmed_at);
    }

    public function test_handover_digest_and_foreign_owner_are_checked(): void
    {
        $handover = $this->publish($this->draft());
        $data = ['decision' => 'confirm', 'digest' => str_repeat('0', 64), 'confirmed' => 1];
        $this->actingAs($this->owner)->post(route('tenant.handovers.respond', $handover), $data)->assertSessionHasErrors('handover');
        $this->actingAs($this->user('tenant'))->post(route('tenant.handovers.respond', $handover), $data)->assertForbidden();
        $this->assertSame('awaiting_tenant', $handover->refresh()->status);
    }

    public function test_handover_pdf_preserves_snapshot_after_equipment_changes(): void
    {
        $handover = $this->complete($this->draft(['photos' => [UploadedFile::fake()->image('kiem-ke.png')]]));
        $this->equipment->update(['name' => 'Tên mới sau bàn giao', 'quantity' => 5]);
        $this->actingAs($this->owner)->get(route('tenant.handovers.show', $handover))->assertOk()->assertSee('Điều hòa')->assertDontSee('Tên mới sau bàn giao');
        $pdf = $this->get(route('tenant.handovers.pdf', $handover))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame(1, $handover->snapshot['items'][0]['quantity']);
    }

    public function test_renewal_requires_admin_offer_and_owner_acceptance_before_changing_terms(): void
    {
        $renewal = $this->renewal();
        $this->actingAs($this->owner)->post(route('tenant.renewals.respond', $renewal), ['decision' => 'accept', 'confirmed' => 1])->assertSessionHasErrors('renewal');
        $this->post(route('admin.renewals.review', $renewal), ['decision' => 'reject', 'admin_note' => 'Không đồng ý'])->assertForbidden();
        $this->offer($renewal);
        $this->assertSame('2026-12-31', $this->contract->refresh()->end_date->toDateString());
        $this->post(route('tenant.renewals.respond', $renewal), ['decision' => 'accept'])->assertSessionHasErrors('confirmed');
        $this->post(route('tenant.renewals.respond', $renewal), ['decision' => 'accept', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame('2027-06-30', $this->contract->refresh()->end_date->toDateString());
        $this->assertSame(3000000, $this->contract->current_monthly_price);
        $this->assertSame(3500000, $this->contract->monthlyPriceOn('2027-01-01'));
        $this->assertSame(3000000, $this->contract->monthlyPriceOn('2026-12-01'));
        $this->post(route('tenant.renewals.respond', $renewal), ['decision' => 'accept', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contract_renewals', 1);
    }

    public function test_renewal_cancellation_needs_no_acceptance_checkbox(): void
    {
        $renewal = $this->renewal();
        $this->actingAs($this->owner)->post(route('tenant.renewals.respond', $renewal), ['decision' => 'cancel'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $renewal->refresh()->status);
        $this->assertSame('2026-12-31', $this->contract->refresh()->end_date->toDateString());
    }

    public function test_renewal_rejects_duplicate_invalid_and_foreign_requests(): void
    {
        $this->actingAs($this->owner)->post(route('tenant.renewals.store', $this->contract), ['requested_end_date' => '2026-12-01'])->assertSessionHasErrors('requested_end_date');
        $this->renewal();
        $this->post(route('tenant.renewals.store', $this->contract), ['requested_end_date' => '2027-06-30'])->assertSessionHasErrors('requested_end_date');
        $this->actingAs($this->user('tenant'))->post(route('tenant.renewals.store', $this->contract), ['requested_end_date' => '2027-06-30'])->assertForbidden();
    }

    public function test_renewal_rejects_expired_or_inactive_contract(): void
    {
        $this->contract->update(['end_date' => '2026-11-27']);
        $this->actingAs($this->owner)->post(route('tenant.renewals.store', $this->contract), ['requested_end_date' => '2027-06-30'])->assertSessionHasErrors('renewal');
        $this->contract->update(['status' => 'terminated']);
        $this->post(route('tenant.renewals.store', $this->contract), ['requested_end_date' => '2027-06-30'])->assertSessionHasErrors('contract');
    }

    public function test_future_invoices_block_price_changes_and_are_never_rewritten(): void
    {
        $renewal = $this->renewal();
        $this->offer($renewal);
        $invoice = Invoice::create(['contract_id' => $this->contract->id, 'type' => 'monthly', 'month' => 1, 'year' => 2027,
            'room_fee' => 3000000, 'total' => 3000000, 'paid_amount' => 0, 'debt' => 3000000, 'status' => 'unpaid', 'due_date' => '2027-01-05']);
        $this->actingAs($this->owner)->post(route('tenant.renewals.respond', $renewal), ['decision' => 'accept', 'confirmed' => 1])->assertSessionHasErrors('renewal');
        $this->assertSame('2026-12-31', $this->contract->refresh()->end_date->toDateString());
        $this->assertSame(3000000, (int) $invoice->refresh()->room_fee);
    }

    public function test_renewal_price_is_used_for_monthly_billing_and_auto_calculation(): void
    {
        $renewal = $this->renewal();
        $this->offer($renewal);
        app(ContractRenewalService::class)->respond($renewal, $this->owner, 'accept');
        $input = ['electricity_old' => 0, 'electricity_new' => 0, 'water_old' => 0, 'water_new' => 0];
        $calculator = app(InvoiceCalculationService::class);
        $old = $calculator->monthly($this->contract->refresh(), $input, Carbon::parse('2026-12-01'), '2026-12-05');
        $new = $calculator->monthly($this->contract, $input, Carbon::parse('2027-01-01'), '2027-01-05');
        $this->assertSame(3000000, $old['room_fee']);
        $this->assertSame(3500000, $new['room_fee']);
        $this->actingAs($this->admin)->get(route('admin.invoices.auto-calculate', ['contract_id' => $this->contract->id, 'year' => 2027, 'month' => 1]))->assertOk()->assertJsonPath('room_fee', 3500000);
        $this->get(route('admin.billing.index', ['period' => '2027-01']))->assertOk()->assertSee('3.500.000 đ');
    }

    public function test_mid_month_expiry_keeps_old_rate_until_next_month(): void
    {
        $this->contract->update(['end_date' => '2026-12-15']);
        $renewal = $this->renewal();
        $this->offer($renewal);
        $this->assertSame('2027-01-01', $renewal->effective_on->toDateString());
        app(ContractRenewalService::class)->respond($renewal, $this->owner, 'accept');
        $this->assertSame(3000000, $this->contract->monthlyPriceOn('2026-12-31'));
    }

    public function test_settlement_links_completed_checkout_closes_residents_and_cancels_pending_renewal(): void
    {
        $resident = app(ContractResidentService::class)->save($this->contract, $this->owner, $this->residentInput());
        $renewal = $this->renewal();
        $handover = $this->complete($this->draft(['kind' => 'checkout']));
        $input = $this->settlementInput(['handover_id' => $handover->id]);
        $service = app(ContractSettlementService::class);
        $settlement = $service->finalize($this->contract, $input, $service->calculate($this->contract, $input), $this->admin->id);
        $this->assertSame($handover->id, $settlement->handover_id);
        $this->assertSame('2026-11-28', $resident->refresh()->moved_out_on->toDateString());
        $this->assertSame('cancelled', $renewal->refresh()->status);
        $this->assertSame('terminated', $this->contract->refresh()->status);
        $this->actingAs($this->owner)->get(route('tenant.handovers.show', $handover))->assertOk();
    }

    public function test_settlement_rejects_draft_wrong_kind_or_different_meter_reading(): void
    {
        $handover = $this->draft(['kind' => 'checkout']);
        $this->actingAs($this->admin)->post(route('admin.settlements.preview', $this->contract), $this->settlementInput(['handover_id' => $handover->id]))->assertSessionHasErrors('handover_id');
        $this->complete($handover);
        $this->post(route('admin.settlements.preview', $this->contract), $this->settlementInput(['handover_id' => $handover->id, 'electricity_new' => 121]))->assertSessionHasErrors('handover_id');
        $this->post(route('admin.settlements.preview', $this->contract), $this->settlementInput(['handover_id' => $handover->id, 'checkout_date' => '2026-11-27']))->assertSessionHasErrors('handover_id');
    }

    public function test_settlement_cannot_be_backdated_before_recorded_resident_arrival(): void
    {
        app(ContractResidentService::class)->save($this->contract, $this->owner, $this->residentInput(['moved_in_on' => '2026-11-20']));
        $this->actingAs($this->admin)->post(route('admin.settlements.preview', $this->contract), $this->settlementInput(['checkout_date' => '2026-11-15']))->assertSessionHasErrors('checkout_date');
    }

    public function test_room_transfer_copies_current_residents_and_closes_the_old_stay(): void
    {
        $resident = app(ContractResidentService::class)->save($this->contract, $this->owner, $this->residentInput());
        $renewal = $this->renewal();
        $room = Room::create(['house_id' => $this->contract->room->house_id, 'name' => 'Phòng chuyển', 'price' => 3200000, 'area' => 25, 'max_occupants' => 2, 'status' => 'available']);
        $this->actingAs($this->admin)->post(route('admin.contracts.transfer', $this->contract), [
            'new_room_id' => $room->id, 'transfer_date' => '2026-11-28', 'new_monthly_price' => 3200000, 'deposit_transfer' => 1000000, 'extra_fee' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $new = Contract::findOrFail($this->contract->refresh()->transferred_to_contract_id);
        $this->assertSame('2026-11-28', $resident->refresh()->moved_out_on->toDateString());
        $this->assertSame('Nguyễn Văn Bình', $new->residents()->sole()->full_name);
        $this->assertSame('2026-11-28', $new->residents()->sole()->moved_in_on->toDateString());
        $this->assertSame('cancelled', $renewal->refresh()->status);
    }

    public function test_new_pages_render_for_both_roles_and_history_is_visible_after_tenant_role_removed(): void
    {
        $resident = app(ContractResidentService::class)->save($this->contract, $this->owner, $this->residentInput());
        $renewal = $this->renewal();
        $handover = $this->complete($this->draft());
        $this->actingAs($this->admin);
        foreach (['admin.equipment.index', 'admin.equipment.create', 'admin.renewals.index', 'admin.handovers.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('admin.residents.create', $this->contract))->assertOk();
        $this->get(route('admin.residents.edit', [$this->contract, $resident]))->assertOk();
        $this->get(route('admin.renewals.show', $renewal))->assertOk();
        $this->get(route('admin.handovers.create', $this->contract))->assertOk();
        $this->actingAs($this->owner)->get(route('tenant.renewals.create', $this->contract))->assertOk();
        $this->owner->syncRoles(['customer']);
        foreach ([route('tenant.contracts.show', $this->contract), route('tenant.renewals.show', $renewal), route('tenant.handovers.show', $handover), route('tenant.residents.index', $this->contract)] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_demo_seeder_is_repeatable_and_preserves_existing_equipment_edits(): void
    {
        $this->admin->update(['email' => 'admin@demo.com']);
        $this->owner->update(['email' => 'tenant@demo.com']);
        $seeder = app(\Database\Seeders\RentalFeaturesDemoSeeder::class);
        $seeder->run();
        $demoEquipment = RoomEquipment::where('asset_code', 'DEMO-R'.$this->contract->room_id.'-FAN')->sole();
        $demoEquipment->update(['condition' => 'broken', 'notes' => 'Giữ nội dung đã nhập']);
        $seeder->run();
        $this->assertDatabaseCount('room_equipment', 4);
        $this->assertDatabaseCount('contract_residents', 1);
        $this->assertDatabaseCount('room_handovers', 1);
        $this->assertDatabaseCount('contract_renewals', 1);
        $this->assertSame('broken', $demoEquipment->refresh()->condition);
        $this->assertSame('draft', RoomHandover::sole()->status);
        $this->assertNull(RoomHandover::sole()->admin_confirmed_at);
    }

    public function test_one_account_cannot_confirm_both_sides_of_a_handover(): void
    {
        $this->owner->assignRole('admin');
        $handover = $this->draft();
        app(RoomHandoverService::class)->submit($handover, $this->owner, 1);
        $handover->refresh();
        $this->actingAs($this->owner)->post(route('tenant.handovers.respond', $handover), [
            'decision' => 'confirm', 'digest' => $handover->digest, 'confirmed' => 1,
        ])->assertSessionHasErrors('handover');
        $this->assertNull($handover->refresh()->tenant_confirmed_at);
    }

    public function test_duplicate_handovers_and_photo_from_a_different_document_are_rejected(): void
    {
        $handover = $this->draft(['photos' => [UploadedFile::fake()->image('checkin.png')]]);
        $checkout = $this->draft(['kind' => 'checkout', 'photos' => [UploadedFile::fake()->image('checkout.png')]]);
        $this->actingAs($this->admin)->post(route('admin.handovers.store', $this->contract), $this->handoverInput())->assertSessionHasErrors('kind');
        $this->get(route('handovers.photo', [$handover, $checkout->photos()->sole()]))->assertNotFound();
    }

    public function test_photo_limit_failure_rolls_back_draft_changes_without_removing_existing_photo(): void
    {
        $handover = $this->draft(['photos' => [UploadedFile::fake()->image('original.png')]]);
        $photo = $handover->photos()->sole();
        $uploads = array_map(fn ($i) => UploadedFile::fake()->image('extra-'.$i.'.png'), range(1, 10));
        $this->actingAs($this->admin)->put(route('admin.handovers.update', $handover), $this->handoverInput([
            'revision' => 1, 'notes' => 'Thay đổi phải được rollback', 'photos' => $uploads,
        ]))->assertSessionHasErrors('photos');
        $this->assertSame('Phòng sạch, đã giao đủ hai chìa khóa.', $handover->refresh()->notes);
        $this->assertSame(1, $handover->photos()->count());
        Storage::disk('private')->assertExists($photo->path);
    }

    public function test_second_renewal_preserves_each_periods_price(): void
    {
        $first = $this->renewal();
        $this->offer($first);
        app(ContractRenewalService::class)->respond($first, $this->owner, 'accept');
        $second = app(ContractRenewalService::class)->request($this->contract->refresh(), $this->owner, ['requested_end_date' => '2027-12-31']);
        app(ContractRenewalService::class)->review($second, $this->admin, ['decision' => 'offer', 'new_end_date' => '2027-12-31', 'new_monthly_price' => 3700000]);
        app(ContractRenewalService::class)->respond($second, $this->owner, 'accept');
        $this->assertSame(3000000, $this->contract->monthlyPriceOn('2026-12-01'));
        $this->assertSame(3500000, $this->contract->monthlyPriceOn('2027-06-01'));
        $this->assertSame(3700000, $this->contract->monthlyPriceOn('2027-07-01'));
    }

    public function test_settlement_uses_renewal_price_in_the_new_period(): void
    {
        $renewal = $this->renewal();
        $this->offer($renewal);
        app(ContractRenewalService::class)->respond($renewal, $this->owner, 'accept');
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        $breakdown = app(ContractSettlementService::class)->calculate($this->contract->refresh(), $this->settlementInput(['checkout_date' => '2027-01-10']));
        $this->assertSame((int) round(3500000 * 10 / 31), $breakdown['invoice']['room_fee']);
    }

    public function test_stale_renewal_offer_and_foreign_acceptance_cannot_change_contract(): void
    {
        $renewal = $this->renewal();
        $this->offer($renewal);
        $this->actingAs($this->user('tenant'))->post(route('tenant.renewals.respond', $renewal), ['decision' => 'accept', 'confirmed' => 1])->assertForbidden();
        $this->contract->update(['end_date' => '2027-01-31']);
        $this->actingAs($this->owner)->post(route('tenant.renewals.respond', $renewal), ['decision' => 'accept', 'confirmed' => 1])->assertSessionHasErrors('renewal');
        $this->assertSame('offered', $renewal->refresh()->status);
    }

    public function test_new_history_prevents_parent_deletion_with_a_validation_message(): void
    {
        $this->draft();
        $this->contract->update(['status' => 'terminated']);
        $this->actingAs($this->admin)->delete(route('admin.contracts.destroy', $this->contract))->assertSessionHasErrors('history');
        $emptyRoom = Room::create(['house_id' => $this->contract->room->house_id, 'name' => 'Phòng thiết bị', 'price' => 1000000, 'max_occupants' => 1, 'status' => 'available']);
        app(RoomEquipmentService::class)->save($emptyRoom, $this->admin, $this->equipmentInput(['asset_code' => 'ROOM-ONLY']));
        $this->delete(route('admin.rooms.destroy', $emptyRoom))->assertSessionHasErrors('history');
        $this->assertDatabaseHas('rooms', ['id' => $emptyRoom->id]);
        $this->assertDatabaseHas('contracts', ['id' => $this->contract->id]);
    }
}
