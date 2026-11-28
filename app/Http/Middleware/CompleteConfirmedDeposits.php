<?php

namespace App\Http\Middleware;

use App\Models\Invoice;
use App\Services\InvoicePaymentService;
use Closure;
use Illuminate\Http\Request;

class CompleteConfirmedDeposits
{
    public function handle(Request $request, Closure $next)
    {
        $invoices = Invoice::deposit()->where('paid_amount', '>', 0)
            ->whereHas('contract', function ($query) use ($request) {
                $query->where('status', 'draft')->whereHas('tenant', fn ($query) => $query->where('user_id', $request->user()->id));
            })->get();
        foreach ($invoices as $invoice) {
            app(InvoicePaymentService::class)->completeConfirmedDeposit($invoice);
        }
        $booking = $request->route('bookingRequest');
        if ($invoices->isNotEmpty() && $booking instanceof \App\Models\BookingRequest && $booking->user_id === $request->user()->id) {
            $booking->refresh();
        }

        return $next($request);
    }
}
