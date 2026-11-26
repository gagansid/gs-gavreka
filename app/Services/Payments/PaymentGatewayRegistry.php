<?php

namespace App\Services\Payments;

use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\PaymentGatewayDriver;
use App\Services\Payments\Drivers\DuitkuDriver;
use App\Services\Payments\Drivers\ManualTransferDriver;
use App\Services\Payments\Drivers\MidtransDriver;
use App\Services\Payments\Drivers\TripayDriver;
use App\Services\Payments\Drivers\XenditDriver;
use InvalidArgumentException;

class PaymentGatewayRegistry
{
    /** @var array<string, PaymentGatewayDriver> */
    private array $drivers;

    public function __construct()
    {
        $this->drivers = [
            PaymentGateway::DRIVER_MIDTRANS => new MidtransDriver,
            PaymentGateway::DRIVER_XENDIT => new XenditDriver,
            PaymentGateway::DRIVER_TRIPAY => new TripayDriver,
            PaymentGateway::DRIVER_DUITKU => new DuitkuDriver,
            PaymentGateway::DRIVER_MANUAL => new ManualTransferDriver,
        ];
    }

    public function driver(string $code): PaymentGatewayDriver
    {
        if (! isset($this->drivers[$code])) {
            throw new InvalidArgumentException("Unsupported payment gateway driver: {$code}");
        }

        return $this->drivers[$code];
    }

    /** @return array<string, PaymentGatewayDriver> */
    public function all(): array
    {
        return $this->drivers;
    }

    /** @return array<string, string> */
    public function options(?string $locale = null): array
    {
        $loc = $locale ?? app()->getLocale();

        return [
            PaymentGateway::DRIVER_MIDTRANS => __('client.provider_midtrans', [], $loc),
            PaymentGateway::DRIVER_XENDIT => __('client.provider_xendit', [], $loc),
            PaymentGateway::DRIVER_TRIPAY => __('client.provider_tripay', [], $loc),
            PaymentGateway::DRIVER_DUITKU => __('client.provider_duitku', [], $loc),
            PaymentGateway::DRIVER_MANUAL => __('client.provider_manual_transfer', [], $loc),
        ];
    }

    public function providerLabel(string $code, ?string $locale = null): string
    {
        return $this->options($locale)[$code] ?? strtoupper($code);
    }

    /** @return array<string, string> */
    public function channelOptions(?string $locale = null): array
    {
        $loc = $locale ?? app()->getLocale();

        return [
            'qris' => __('client.channel_qris', [], $loc),
            'va' => __('client.channel_va', [], $loc),
            'ewallet' => __('client.channel_ewallet', [], $loc),
            'card' => __('client.channel_card', [], $loc),
            'retail' => __('client.channel_retail', [], $loc),
            'bank_transfer' => __('client.channel_bank_transfer', [], $loc),
        ];
    }
}
