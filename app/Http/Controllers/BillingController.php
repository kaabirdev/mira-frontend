<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Project;
use App\Support\Payments\GatewayException;
use App\Support\Payments\GatewayManager;
use App\Support\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BillingController extends Controller
{
    public function checkout(Request $request, PaymentService $service)
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer'],
            'plan_id' => ['required', 'integer'],
            'billing_cycle' => ['required', 'in:month,year'],
            'gateway' => ['required', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();

        $project = Project::query()
            ->where('user_id', $user->id)
            ->find((int) $data['project_id']);

        if (! $project) {
            throw ValidationException::withMessages(['project_id' => 'Select one of your own projects.']);
        }

        $plan = Plan::query()->find((int) $data['plan_id']);
        if (! $plan) {
            throw ValidationException::withMessages(['plan_id' => 'Select a valid plan.']);
        }

        $gateway = PaymentGateway::query()->where('code', $data['gateway'])->first();
        if (! $gateway) {
            throw ValidationException::withMessages(['gateway' => 'Select a valid payment gateway.']);
        }

        $idempotencyKey = null;
        if (! empty($data['idempotency_key'])) {
            $cleaned = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $data['idempotency_key']);
            $idempotencyKey = $cleaned !== '' ? substr($cleaned, 0, 100) : null;
        }

        try {
            $payment = $service->createCheckout($user, $project, $plan, $gateway, $data['billing_cycle'], [
                'name' => $data['name'] ?? $user->name,
                'email' => $data['email'] ?? $user->email,
                'phone' => $data['phone'] ?? '',
            ], $idempotencyKey);
        } catch (GatewayException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }

        $redirectUrl = (string) ($payment->metadata['checkout_url'] ?? '');

        if ($redirectUrl === '') {
            if ($payment->status === 'pending') {
                // An idempotent retry of a pending payment whose checkout URL was never stored.
                try {
                    if (! $payment->gateway) {
                        throw new GatewayException('The payment gateway is not configured.');
                    }
                    $driver = GatewayManager::driver($payment->gateway);
                    $result = $driver->createCheckout($payment);
                    $redirectUrl = (string) $result['redirect_url'];
                    $payment->forceFill([
                        'gateway_order_id' => $result['gateway_order_id'] ?? $payment->gateway_order_id,
                        'metadata' => array_merge((array) $payment->metadata, (array) $result['metadata'], ['checkout_url' => $redirectUrl]),
                        'gateway_response' => $result['response'] ?? $payment->gateway_response,
                    ])->save();
                } catch (\Throwable $e) {
                    $message = 'The checkout session could not be resumed. Please close this dialog and try again.';

                    if ($request->expectsJson()) {
                        return response()->json(['message' => $message], 422);
                    }

                    return back()->withInput()->with('error', $message);
                }
            } else {
                $message = 'This checkout is no longer available. Please start a new checkout.';

                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 422);
                }

                return back()->withInput()->with('error', $message);
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'redirect_url' => $redirectUrl,
                'payment' => $payment->reference,
            ]);
        }

        return view('payments.redirect', [
            'url' => $redirectUrl,
            'payment' => $payment,
            'gateway' => $gateway,
        ]);
    }

    public function invoice(Request $request, Invoice $invoice)
    {
        abort_unless((int) $invoice->user_id === (int) $request->user()->id, 404);

        $invoice->load(['payment.gateway']);
        $payment = $invoice->payment;

        return view('payments.invoice', [
            'invoice' => $invoice,
            'payment' => $payment,
            'forAdmin' => false,
        ]);
    }
}
