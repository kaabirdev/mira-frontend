<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Support\Payments\PaymentService;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function return(Request $request, string $code, PaymentService $service)
    {
        $reference = trim((string) $request->query('payment', ''));

        $payment = Payment::query()
            ->where('gateway_code', $code)
            ->where('reference', $reference)
            ->first();

        abort_unless($payment, 404);

        $result = $service->processReturn($payment, $request);
        $status = (string) $result['status'];
        $message = (string) $result['message'];
        $tone = in_array($status, ['paid', 'partially_refunded'], true)
            ? 'success'
            : (in_array($status, ['failed', 'cancelled', 'expired'], true) ? 'error' : 'info');

        if (auth()->check() && (int) auth()->id() === (int) $payment->user_id) {
            return redirect()
                ->route('dashboard.usage', ['payment' => $payment->reference])
                ->with('payment_status', $message)
                ->with('payment_tone', $tone);
        }

        return redirect()->route('login')->with('status', $message);
    }

    public function webhook(Request $request, string $code, PaymentService $service)
    {
        $result = $service->processWebhook($code, $request, $request->getContent());

        return response()->json($result['body'], $result['status']);
    }

}
