<?php

namespace App\Http\Controllers;

use App\Models\BookingRequest;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Services\InvoicePaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use PayOS\PayOS;
use RuntimeException;
use Throwable;

class PaymentController extends Controller
{
    private $payOS;

    private function gateway(): PayOS
    {
        if (! $this->payOS) {
            $credentials = config('services.payos');
            if (empty($credentials['client_id']) || empty($credentials['api_key']) || empty($credentials['checksum_key'])) {
                throw new RuntimeException('PayOS is not configured.');
            }
            $this->payOS = new PayOS($credentials['client_id'], $credentials['api_key'], $credentials['checksum_key']);
        }

        return $this->payOS;
    }

    public function createPaymentLink(Request $request, Invoice $invoice)
    {
        $invoice->load('contract.tenant');
        abort_unless($request->user()->hasRole('admin') || $invoice->contract->tenant->user_id === $request->user()->id, 403);
        abort_if($invoice->voided_at, 409, 'Hóa đơn đã hủy hoặc tất toán.');

        if ($invoice->type === 'deposit') {
            $booking = BookingRequest::where('contract_id', $invoice->contract_id)->firstOrFail();
            Gate::authorize('pay', $booking);
        }

        $order = DB::transaction(function () use ($invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            abort_if($invoice->voided_at, 409, 'Hóa đơn đã hủy hoặc tất toán.');
            $amount = max(0, (int) $invoice->total - $invoice->net_paid_amount);
            if ($amount === 0) {
                return null;
            }

            return $invoice->paymentOrders()->where('status', 'pending')->where('amount', $amount)->latest('id')->first()
                ?? $invoice->paymentOrders()->create([
                    'order_code' => random_int(1000000000000, 99999999999999),
                    'amount' => $amount,
                ]);
        });

        if (! $order) {
            return back()->with('success', 'Hóa đơn này đã được thanh toán đầy đủ.');
        }
        if (! $order->wasRecentlyCreated && ! $order->checkout_url) {
            abort(409, 'Link thanh toán đang được tạo. Vui lòng thử lại sau.');
        }

        try {
            if (! $order->checkout_url) {
                $response = $this->gateway()->createPaymentLink([
                    'orderCode' => $order->order_code,
                    'amount' => (int) $order->amount,
                    'description' => 'HD'.$invoice->id,
                    'returnUrl' => route('payment.success'),
                    'cancelUrl' => route('payment.cancel'),
                ]);
                $order->update(['checkout_url' => $response['checkoutUrl']]);
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'checkoutUrl' => $order->checkout_url, 'orderCode' => $order->order_code]);
            }

            return redirect()->away($order->checkout_url);
        } catch (Throwable $exception) {
            $order->update(['status' => 'failed']);
            Log::error('PayOS checkout failed.', ['order_id' => $order->id, 'exception' => $exception::class]);

            return $request->wantsJson()
                ? response()->json(['message' => 'Chưa thể tạo link thanh toán. Vui lòng liên hệ quản lý.'], 503)
                : back()->withErrors(['payment' => 'Chưa thể tạo link thanh toán. Vui lòng liên hệ quản lý.']);
        }
    }

    public function paymentSuccess(Request $request, InvoicePaymentService $payments)
    {
        $data = $request->validate(['orderCode' => ['nullable', 'integer', 'min:1']]);
        $orderCode = $data['orderCode'] ?? null;
        $confirmed = false;
        $requiresReview = false;
        $activatedContractId = null;
        $canCheckPayment = false;
        $retryUrl = null;
        if ($orderCode && $request->user()) {
            $order = PaymentOrder::with('invoice.contract.tenant')->where('order_code', $orderCode)->first();
            if ($order && ($request->user()->hasRole('admin') || $order->invoice->contract->tenant->user_id === $request->user()->id)) {
                if ($order->status === 'pending') {
                    try {
                        $this->synchronizePaidOrder($order, $payments);
                    } catch (Throwable $exception) {
                        Log::warning('PayOS payment confirmation failed.', [
                            'order_id' => $order->id,
                            'exception' => $exception::class,
                        ]);
                    }
                }
                $payments->completeConfirmedDeposit($order->invoice);
                $order->refresh()->load('invoice.contract');
                $confirmed = $order->status === 'paid';
                $requiresReview = $order->status === 'review';
                if ($confirmed && $order->invoice->type === 'deposit' && $order->invoice->contract->status === 'active') {
                    $activatedContractId = $order->invoice->contract_id;
                }
                $canCheckPayment = $order->status === 'pending';
                $check = max(0, min(12, $request->integer('check')));
                if ($canCheckPayment && $check < 12) {
                    $retryUrl = route('payment.success', ['orderCode' => $orderCode, 'check' => $check + 1]);
                }
            }
        }

        return view('payment.success', compact(
            'orderCode', 'confirmed', 'requiresReview', 'activatedContractId', 'canCheckPayment', 'retryUrl'
        ));
    }

    private function synchronizePaidOrder(PaymentOrder $order, InvoicePaymentService $payments): void
    {
        // The SDK verifies the provider's response signature; return URL parameters are not payment evidence.
        $information = $this->gateway()->getPaymentLinkInformation($order->order_code);
        if (($information['status'] ?? null) !== 'PAID') {
            return;
        }

        $information = validator($information, [
            'orderCode' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'amountPaid' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'transactions' => ['required', 'array', 'min:1'],
            'transactions.*.amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'transactions.*.reference' => ['required', 'string', 'max:150', 'distinct:strict'],
        ])->validate();

        if ((int) $information['orderCode'] !== $order->order_code
            || (int) $information['amount'] !== (int) $order->amount
            || (int) $information['amountPaid'] < (int) $order->amount
            || array_sum(array_column($information['transactions'], 'amount')) !== (int) $information['amountPaid']) {
            throw new RuntimeException('PayOS payment information does not match the order.');
        }

        // Reuse the webhook receipt references so either arrival order is safe.
        DB::transaction(function () use ($information, $order, $payments) {
            foreach ($information['transactions'] as $transaction) {
                $payments->record($order->invoice, (int) $transaction['amount'], $transaction['reference'], $order);
            }
        }, 3);
    }

    public function paymentCancel(Request $request)
    {
        $data = $request->validate(['orderCode' => ['nullable', 'integer', 'min:1']]);

        return view('payment.cancel', ['orderCode' => $data['orderCode'] ?? null]);
    }

    public function handleWebhook(Request $request, InvoicePaymentService $payments)
    {
        try {
            $data = $this->gateway()->verifyPaymentWebhookData($request->all());
        } catch (Throwable $exception) {
            return response()->json(['error' => -1, 'message' => 'Invalid payment signature.'], 400);
        }

        if (($data['code'] ?? null) !== '00') {
            return response()->json(['error' => 0, 'message' => 'Ok']);
        }

        $data = validator($data, [
            'orderCode' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'reference' => ['required', 'string', 'max:150'],
        ])->validate();

        $order = PaymentOrder::where('order_code', $data['orderCode'])->first();
        if (! $order) {
            Log::warning('Unknown verified PayOS order.', ['order_code' => $data['orderCode']]);

            return response()->json(['error' => 0, 'message' => 'Unknown order.']);
        }

        $payments->record($order->invoice, (int) $data['amount'], $data['reference'], $order);

        return response()->json(['error' => 0, 'message' => 'Ok', 'data' => null]);
    }
}
