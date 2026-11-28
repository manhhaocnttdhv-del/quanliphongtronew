<?php

namespace Tests\Feature;

use App\Http\Controllers\PaymentController;
use App\Models\BookingRequest;
use App\Models\Contract;
use App\Models\House;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Booking\BookingExpiryService;
use App\Services\InvoicePaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PayOS\PayOS;
use ReflectionClass;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DepositPaymentConfirmationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        foreach (['admin', 'tenant', 'customer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function fixture(): array
    {
        $user = User::factory()->create();
        $user->assignRole('tenant');
        $tenant = Tenant::create(['user_id' => $user->id, 'cccd' => sprintf('%012d', $user->id)]);
        $house = House::create(['name' => 'Deposit QA', 'address' => 'QA address', 'is_active' => true]);
        $room = Room::create([
            'house_id' => $house->id, 'name' => 'Deposit QA room', 'floor' => 1,
            'price' => 2500000, 'max_occupants' => 2, 'area' => 25, 'status' => 'reserved',
        ]);
        $contract = Contract::create([
            'room_id' => $room->id, 'tenant_id' => $tenant->id,
            'start_date' => today()->addDays(4), 'end_date' => today()->addYear(),
            'deposit' => 1000000, 'monthly_price' => 2500000, 'occupants' => 1,
            'status' => 'draft', 'signed_at' => now(), 'signature_path' => 'qa/signature.png',
        ]);
        $booking = BookingRequest::create([
            'user_id' => $user->id, 'room_id' => $room->id, 'tenant_id' => $tenant->id,
            'contract_id' => $contract->id, 'cccd' => $tenant->cccd, 'phone' => '0900000000',
            'desired_move_in_date' => $contract->start_date, 'desired_occupants' => 1,
            'desired_lease_months' => 12, 'deposit_amount' => 1000000,
            'status' => 'approved', 'approved_at' => now(),
        ]);
        $invoice = Invoice::create([
            'contract_id' => $contract->id, 'type' => 'deposit', 'month' => null, 'year' => null,
            'room_fee' => 0, 'total' => 1000000, 'paid_amount' => 0, 'debt' => 1000000,
            'due_date' => today()->addDays(2), 'status' => 'unpaid',
        ]);
        $order = PaymentOrder::create([
            'invoice_id' => $invoice->id, 'order_code' => 990026000001, 'amount' => 1000000,
            'checkout_url' => 'https://example.invalid/qa-checkout',
        ]);

        return compact('user', 'tenant', 'house', 'room', 'contract', 'booking', 'invoice', 'order');
    }

    private function paidInformation(array $extra = []): array
    {
        return array_replace([
            'orderCode' => 990026000001, 'amount' => 1000000, 'amountPaid' => 1000000,
            'amountRemaining' => 0, 'status' => 'PAID',
            'transactions' => [['amount' => 1000000, 'reference' => 'QA-DEPOSIT-CONFIRM']],
        ], $extra);
    }

    private function gateway(?array $information, bool $expected = true, bool $fails = false): void
    {
        $gateway = Mockery::mock(PayOS::class);
        if ($expected) {
            $expectation = $gateway->shouldReceive('getPaymentLinkInformation')->once()->with(990026000001);
            if ($fails) {
                $expectation->andThrow(new RuntimeException('QA provider unavailable'));
            } else {
                $expectation->andReturn($information);
            }
        } else {
            $gateway->shouldNotReceive('getPaymentLinkInformation');
        }
        $gateway->shouldReceive('verifyPaymentWebhookData')->andReturnUsing(
            fn (array $payload): array => $payload['data']
        );
        $reflection = new ReflectionClass(PaymentController::class);
        $controller = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('payOS')->setValue($controller, $gateway);
        $this->app->instance(PaymentController::class, $controller);
    }

    private function returnUrl(array $extra = []): string
    {
        return route('payment.success', ['orderCode' => 990026000001] + $extra);
    }

    public function test_confirmed_deposit_immediately_activates_the_contract_on_return(): void
    {
        $fixture = $this->fixture();
        $this->gateway($this->paidInformation());

        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()
            ->assertSee('Hợp đồng đã có hiệu lực')
            ->assertViewHas('confirmed', true)
            ->assertViewHas('activatedContractId', $fixture['contract']->id)
            ->assertViewHas('retryUrl', null);

        $this->assertSame('active', $fixture['contract']->fresh()->status);
        $this->assertSame('rented', $fixture['room']->fresh()->status);
        $this->assertSame('paid', $fixture['invoice']->fresh()->status);
        $this->assertNotNull($fixture['booking']->fresh()->deposit_paid_at);
        $this->assertSame(1, $fixture['invoice']->payments()->count());
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.contracts.index'))->assertOk()
            ->assertSee('Hiệu lực')->assertDontSee('Chờ hoàn tất thủ tục');
    }

    public function test_return_reloads_and_later_webhooks_do_not_duplicate_a_receipt(): void
    {
        $fixture = $this->fixture();
        $information = $this->paidInformation();
        $this->gateway($information);
        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk();
        $this->get($this->returnUrl())->assertOk()->assertViewHas('confirmed', true);
        $this->postJson('/payment/payos_transfer_handler', [
            'data' => ['code' => '00', 'orderCode' => 990026000001,
                'amount' => 1000000, 'reference' => 'QA-DEPOSIT-CONFIRM'],
        ])->assertOk();

        $this->assertSame(1000000, (int) $fixture['invoice']->fresh()->paid_amount);
        $this->assertSame(1000000, (int) $fixture['order']->fresh()->paid_amount);
        $this->assertSame(1, $fixture['invoice']->payments()->count());
        $this->assertSame(1, $fixture['booking']->audits()->where('event', 'deposit_paid')->count());
    }

    public function test_gateway_confirmation_combines_partial_receipts_without_counting_them_twice(): void
    {
        $fixture = $this->fixture();
        app(InvoicePaymentService::class)->record($fixture['invoice'], 400000, 'QA-PART-1', $fixture['order']);
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
        $this->gateway($this->paidInformation([
            'transactions' => [
                ['amount' => 400000, 'reference' => 'QA-PART-1'],
                ['amount' => 600000, 'reference' => 'QA-PART-2'],
            ],
        ]));

        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()->assertViewHas('confirmed', true);
        $this->assertSame('active', $fixture['contract']->fresh()->status);
        $this->assertSame(1000000, (int) $fixture['invoice']->fresh()->paid_amount);
        $this->assertSame(2, $fixture['invoice']->payments()->count());
    }

    public function test_pending_gateway_result_ignores_a_forged_success_parameter_and_retries(): void
    {
        $fixture = $this->fixture();
        $this->gateway($this->paidInformation([
            'status' => 'PENDING', 'amountPaid' => 0, 'amountRemaining' => 1000000, 'transactions' => [],
        ]));

        $this->actingAs($fixture['user'])->get($this->returnUrl(['status' => 'PAID', 'code' => '00']))
            ->assertOk()->assertViewHas('confirmed', false)
            ->assertViewHas('retryUrl', route('payment.success', ['orderCode' => 990026000001, 'check' => 1]));
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
        $this->assertSame(0, $fixture['invoice']->payments()->count());
    }

    public function test_partial_payment_does_not_activate_the_contract(): void
    {
        $fixture = $this->fixture();
        $this->gateway($this->paidInformation([
            'status' => 'PROCESSING', 'amountPaid' => 400000, 'amountRemaining' => 600000,
            'transactions' => [['amount' => 400000, 'reference' => 'QA-PARTIAL']],
        ]));
        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()
            ->assertViewHas('confirmed', false)->assertViewHas('activatedContractId', null);
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
        $this->assertSame('reserved', $fixture['room']->fresh()->status);
    }

    public function test_guests_and_other_users_cannot_reconcile_another_tenants_order(): void
    {
        $fixture = $this->fixture();
        $this->gateway(null, false);
        $this->get($this->returnUrl())->assertOk()->assertViewHas('retryUrl', null);
        $other = User::factory()->create();
        $other->assignRole('tenant');
        $this->actingAs($other)->get($this->returnUrl())->assertOk()->assertViewHas('retryUrl', null);
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
        $this->assertSame(0, $fixture['invoice']->payments()->count());
    }

    public function test_admin_can_reconcile_a_paid_deposit(): void
    {
        $fixture = $this->fixture();
        $this->gateway($this->paidInformation());
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get($this->returnUrl())->assertOk()->assertViewHas('confirmed', true)
            ->assertSee(route('admin.contracts.show', $fixture['contract']), false);
        $this->assertSame('active', $fixture['contract']->fresh()->status);
    }

    /** @dataProvider invalidInformation */
    public function test_invalid_gateway_information_cannot_record_or_activate_a_deposit(array $changes): void
    {
        $fixture = $this->fixture();
        $this->gateway($this->paidInformation($changes));
        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()->assertViewHas('confirmed', false);
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
        $this->assertSame(0, $fixture['invoice']->payments()->count());
    }

    public static function invalidInformation(): array
    {
        return [
            'different order' => [['orderCode' => 990026000002]],
            'different order amount' => [['amount' => 2000000]],
            'missing transactions' => [['transactions' => []]],
            'incomplete transactions' => [['transactions' => [['amount' => 999999, 'reference' => 'QA-BAD']]]],
            'missing reference' => [['transactions' => [['amount' => 1000000]]]],
            'duplicate references' => [['transactions' => [
                ['amount' => 500000, 'reference' => 'QA-DUP'],
                ['amount' => 500000, 'reference' => 'QA-DUP'],
            ]]],
        ];
    }

    public function test_gateway_failure_keeps_the_payment_pending_and_the_page_available(): void
    {
        $fixture = $this->fixture();
        $this->gateway(null, true, true);
        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()
            ->assertSee('Đang xác minh thanh toán')->assertViewHas('confirmed', false);
        $this->assertSame(0, $fixture['invoice']->payments()->count());
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
    }

    public function test_late_confirmed_deposit_does_not_reactivate_a_cancelled_booking(): void
    {
        $fixture = $this->fixture();
        $fixture['booking']->update(['approved_at' => now()->subHours(49)]);
        app(BookingExpiryService::class)->expireOverdue();
        $this->gateway($this->paidInformation());
        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()
            ->assertViewHas('activatedContractId', null);
        $this->assertSame('cancelled', $fixture['contract']->fresh()->status);
        $this->assertSame('available', $fixture['room']->fresh()->status);
        $this->assertTrue($fixture['invoice']->payments()->firstOrFail()->requires_review);
        $this->assertNull($fixture['booking']->fresh()->deposit_paid_at);
    }

    public function test_confirmation_does_not_bypass_an_unsigned_contract(): void
    {
        $fixture = $this->fixture();
        $fixture['contract']->update(['signed_at' => null, 'signature_path' => null]);
        $this->gateway($this->paidInformation());
        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()
            ->assertViewHas('activatedContractId', null);
        $this->assertSame('draft', $fixture['contract']->fresh()->status);
        $this->assertTrue($fixture['invoice']->payments()->firstOrFail()->requires_review);
    }

    public function test_automatic_rechecks_are_bounded_and_manual_check_remains_available(): void
    {
        $fixture = $this->fixture();
        $this->gateway($this->paidInformation(['status' => 'PENDING']));
        $this->actingAs($fixture['user'])->get($this->returnUrl(['check' => 12]))->assertOk()
            ->assertViewHas('retryUrl', null)->assertSee('Kiểm tra lại thanh toán');
    }

    public function test_paid_webhook_already_activates_a_contract_without_another_gateway_request(): void
    {
        $fixture = $this->fixture();
        app(InvoicePaymentService::class)->record(
            $fixture['invoice'], 1000000, 'QA-WEBHOOK-FIRST', $fixture['order']
        );
        $this->gateway(null, false);
        $this->actingAs($fixture['user'])->get($this->returnUrl())->assertOk()
            ->assertViewHas('confirmed', true)->assertSee('Hợp đồng đã có hiệu lực');
        $this->assertSame('active', $fixture['contract']->fresh()->status);
    }
}
