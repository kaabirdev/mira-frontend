<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Support\AuditLogger;
use App\Support\Payments\GatewayManager;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentGatewayController extends Controller
{
    public function index()
    {
        $gateways = PaymentGateway::query()->orderBy('sort')->orderBy('id')->get();
        $meta = [];

        foreach ($gateways as $gateway) {
            try {
                $driver = $gateway->driver();
                $meta[$gateway->id] = [
                    'name' => $driver->name(),
                    'currencies' => $driver->supportedCurrencies(),
                    'webhook' => $driver->supportsWebhook(),
                    'configured' => $driver->isConfigured(),
                    'error' => null,
                ];
            } catch (\Throwable $e) {
                $meta[$gateway->id] = [
                    'name' => $gateway->name,
                    'currencies' => [],
                    'webhook' => false,
                    'configured' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return view('admin.billing.gateways.index', [
            'gateways' => $gateways,
            'meta' => $meta,
            'notes' => (string) mira_setting('billing.notes', ''),
        ]);
    }

    public function edit(PaymentGateway $gateway)
    {
        $driver = $gateway->driver();
        $credentials = is_array($gateway->credentials) ? $gateway->credentials : [];
        $credentialIssues = $credentials !== [] ? $driver->validateCredentials($credentials) : [];

        return view('admin.billing.gateways.edit', [
            'gateway' => $gateway,
            'driver' => $driver,
            'fields' => $driver->credentialFields(),
            'currencies' => $driver->supportedCurrencies(),
            'storedCredentials' => $credentials,
            'credentialIssues' => array_values(array_unique($credentialIssues)),
            'settings' => is_array($gateway->settings) ? $gateway->settings : [],
        ]);
    }

    public function update(Request $request, PaymentGateway $gateway)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'mode' => ['required', Rule::in(['sandbox', 'live'])],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'exchange_rate' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'is_enabled' => ['nullable', 'boolean'],
            'credentials' => ['nullable', 'array'],
        ]);

        $currency = strtoupper((string) $data['currency']);
        $driver = $gateway->driver();

        if (! in_array($currency, $driver->supportedCurrencies(), true)) {
            return back()->withErrors(['currency' => $driver->name().' does not support '.$currency.'.'])->withInput();
        }

        $old = is_array($gateway->credentials) ? $gateway->credentials : [];
        $merged = $old;

        foreach ($driver->credentialFields() as $field) {
            $key = $field['key'];
            $incoming = $request->input('credentials.'.$key);
            $value = is_string($incoming) ? trim($incoming) : '';
            $writeOnly = in_array($field['type'] ?? 'text', ['secret', 'textarea'], true);

            if ($writeOnly && $value === '' && isset($old[$key]) && trim((string) $old[$key]) !== '') {
                continue;
            }

            if ($value === '' && ! ($field['required'] ?? false)) {
                unset($merged[$key]);
                continue;
            }

            $merged[$key] = $value;
        }

        $probe = new PaymentGateway([
            'code' => $gateway->code,
            'name' => $data['name'],
            'mode' => $data['mode'],
            'currency' => $currency,
        ]);
        $probe->credentials = $merged;
        $probe->settings = is_array($gateway->settings) ? $gateway->settings : [];

        $probeDriver = GatewayManager::driver($probe);
        $errors = $probeDriver->validateCredentials($merged);

        if ($errors !== []) {
            return back()->withErrors(['credentials' => implode(' ', $errors)])->withInput();
        }

        $enabled = $request->boolean('is_enabled');
        if ($enabled && ! $probeDriver->isConfigured()) {
            return back()->withErrors(['is_enabled' => 'Complete the required credentials before enabling this gateway.'])->withInput();
        }

        $gateway->update([
            'name' => $data['name'],
            'mode' => $data['mode'],
            'currency' => $currency,
            'exchange_rate' => $data['exchange_rate'],
            'credentials' => $merged,
            'is_enabled' => $enabled,
            'settings' => is_array($gateway->settings) ? $gateway->settings : [],
        ]);

        AuditLogger::log('payment_gateway.updated', 'Updated payment gateway "'.$gateway->name.'"', $gateway, [
            'code' => $gateway->code,
            'mode' => $gateway->mode,
            'enabled' => $gateway->is_enabled,
            'credential_fields' => array_keys($merged),
        ]);

        return redirect()->route('admin.billing.gateways.index')->with('status', $gateway->name.' updated.');
    }

    public function toggle(PaymentGateway $gateway)
    {
        $enable = ! $gateway->is_enabled;

        if ($enable && ! $gateway->isConfigured()) {
            return back()->with('error', 'Complete the required credentials before enabling '.$gateway->name.'.');
        }

        $gateway->update(['is_enabled' => $enable]);

        AuditLogger::log('payment_gateway.toggled', ($enable ? 'Enabled' : 'Disabled').' payment gateway "'.$gateway->name.'"', $gateway, [
            'code' => $gateway->code,
            'enabled' => $enable,
        ]);

        return back()->with('status', $gateway->name.($enable ? ' enabled.' : ' disabled.'));
    }
}
