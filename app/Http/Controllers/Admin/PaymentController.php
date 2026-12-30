<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Support\AuditLogger;
use App\Support\Payments\GatewayException;
use App\Support\Payments\Money;
use App\Support\Payments\PaymentService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = Payment::query()->with(['user:id,name,email', 'gateway:id,name,code', 'project:id,name', 'plan:id,name']);

        $status = (string) $request->query('status', '');
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $gatewayCode = (string) $request->query('gateway', '');
        if ($gatewayCode !== '') {
            $query->where('gateway_code', $gatewayCode);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('gateway_order_id', 'like', "%{$search}%")
                    ->orWhere('gateway_payment_id', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($u) use ($search) {
                        $u->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");
                    });
            });
        }

        $payments = $query->latest('id')->paginate(25)->withQueryString();
        $counts = Payment::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $gateways = PaymentGateway::query()->orderBy('sort')->orderBy('id')->get(['id', 'code', 'name']);
        $paidByCurrency = Payment::query()
            ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
            ->selectRaw('currency, sum(amount) as total, sum(refunded_amount) as refunded')
            ->groupBy('currency')
            ->get();

        return view('admin.billing.payments.index', compact('payments', 'counts', 'gateways', 'paidByCurrency', 'status', 'gatewayCode', 'search'));
    }

    public function show(Payment $payment)
    {
        $payment->load([
            'user',
            'project',
            'plan',
            'gateway',
            'refunds' => fn ($q) => $q->with('admin:id,name')->latest('id'),
            'invoice',
            'subscription',
            'events' => fn ($q) => $q->latest('id')->limit(50),
        ]);

        $pendingRefunds = (int) $payment->refunds->where('status', 'pending')->sum('amount');
        $availableRefund = max(0, (int) $payment->amount - (int) $payment->refunded_amount - $pendingRefunds);

        return view('admin.billing.payments.show', compact('payment', 'availableRefund'));
    }

    public function refund(Request $request, Payment $payment, PaymentService $service)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $amount = Money::toMinor((float) $data['amount'], $payment->currency);

        try {
            $refund = $service->refund($payment, $amount, $data['reason'] ?? null, auth('admin')->user());
        } catch (GatewayException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'The refund could not be processed: '.$e->getMessage());
        }

        AuditLogger::log('payment.refunded', 'Refunded '.Money::format($refund->amount, $refund->currency).' on payment '.$payment->reference, $payment, [
            'refund_uuid' => $refund->uuid,
            'amount' => $refund->amount,
            'status' => $refund->status,
        ]);

        if ($refund->status === 'failed') {
            return back()->with('error', 'Refund failed: '.($refund->failure_reason ?: 'The gateway rejected the refund.'));
        }

        $message = $refund->status === 'completed'
            ? 'Refund completed.'
            : 'Refund submitted and pending confirmation from the gateway.';

        return redirect()->route('admin.billing.payments.show', $payment)->with('status', $message);
    }

    public function reconcile(Payment $payment, PaymentService $service)
    {
        $gateway = $payment->gateway;

        if (! $gateway) {
            return back()->with('error', 'The payment gateway for this payment no longer exists.');
        }

        try {
            $result = $gateway->driver()->reconcile($payment);
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not reach the gateway: '.$e->getMessage());
        }

        if (! is_array($result)) {
            return back()->with('status', 'The gateway did not return a status update for this payment.');
        }

        if (($result['status'] ?? 'pending') === 'pending') {
            return back()->with('status', 'The gateway still reports this payment as pending.');
        }

        $service->applyGatewayResult($payment, $result, 'admin');

        AuditLogger::log('payment.reconciled', 'Reconciled payment '.$payment->reference, $payment, [
            'gateway_status' => $result['status'] ?? null,
        ]);

        return back()->with('status', 'Payment refreshed: '.$payment->fresh()->statusLabel().'.');
    }

    public function invoice(Payment $payment)
    {
        $invoice = $payment->invoice;
        abort_unless($invoice, 404);

        $invoice->load('payment.gateway');

        return view('payments.invoice', [
            'invoice' => $invoice,
            'payment' => $invoice->payment,
            'forAdmin' => true,
        ]);
    }
}
