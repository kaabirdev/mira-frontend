<?php

namespace App\Support\Payments;

use App\Models\PaymentGateway;
use App\Support\Payments\Drivers\BkashDriver;
use App\Support\Payments\Drivers\NagadDriver;
use App\Support\Payments\Drivers\PayPalDriver;
use App\Support\Payments\Drivers\PaystackDriver;
use App\Support\Payments\Drivers\RazorpayDriver;
use App\Support\Payments\Drivers\SslCommerzDriver;
use App\Support\Payments\Drivers\StripeDriver;
use InvalidArgumentException;

class GatewayManager
{
    /** @var array<string, class-string<GatewayDriver>> */
    public const DRIVERS = [
        'stripe' => StripeDriver::class,
        'paypal' => PayPalDriver::class,
        'razorpay' => RazorpayDriver::class,
        'paystack' => PaystackDriver::class,
        'sslcommerz' => SslCommerzDriver::class,
        'bkash' => BkashDriver::class,
        'nagad' => NagadDriver::class,
    ];

    public static function driver(PaymentGateway $gateway): GatewayDriver
    {
        $class = self::DRIVERS[$gateway->code] ?? null;

        if (! $class) {
            throw new InvalidArgumentException('Unsupported payment gateway: '.$gateway->code);
        }

        return new $class($gateway);
    }

    public static function forCode(string $code, ?PaymentGateway $gateway = null): GatewayDriver
    {
        $gateway ??= PaymentGateway::query()->where('code', $code)->first();

        if (! $gateway) {
            throw new GatewayException('Payment gateway is not configured: '.$code);
        }

        return self::driver($gateway);
    }

    /**
     * @return array<string, array{name: string, currencies: array<int, string>}>
     */
    public static function definitions(?PaymentGateway $template = null): array
    {
        $definitions = [];

        foreach (array_keys(self::DRIVERS) as $code) {
            $gateway = $template ? new PaymentGateway(['code' => $code, 'name' => ucfirst($code)]) : new PaymentGateway(['code' => $code, 'name' => ucfirst($code)]);
            $driver = self::driver($gateway);
            $definitions[$code] = [
                'name' => $driver->name(),
                'currencies' => $driver->supportedCurrencies(),
                'webhook' => $driver->supportsWebhook(),
                'fields' => $driver->credentialFields(),
            ];
        }

        return $definitions;
    }
}
