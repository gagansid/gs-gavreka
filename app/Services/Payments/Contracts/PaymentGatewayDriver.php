<?php

namespace App\Services\Payments\Contracts;

use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

interface PaymentGatewayDriver
{
    public function driverCode(): string;

    /**
     * Required credential field names for a given mode ('sandbox' or 'production').
     *
     * @return list<string>
     */
    public function requiredFieldsFor(string $mode): array;

    /**
     * Read-only API endpoint URLs displayed per mode in Admin configuration.
     *
     * @return array{sandbox: string, production: string}
     */
    public function endpoints(): array;

    /**
     * Structured step-by-step setup guide in the requested locale ('id' or 'en').
     *
     * @return array{
     *   provider: string,
     *   title: string,
     *   summary: string,
     *   prerequisites: list<string>,
     *   sandbox_steps: list<string>,
     *   production_steps: list<string>,
     *   field_mapping: list<array{provider_field: string, gavreka_field: string, note: string}>,
     *   webhook_instructions: list<string>,
     *   simulation_steps: list<string>,
     *   go_live_checklist: list<string>
     * }
     */
    public function setupGuide(string $locale, string $webhookUrl, string $returnUrl): array;

    /**
     * Tests connectivity and credential validity for the specified mode ('sandbox' or 'production').
     *
     * @return array{ok: bool, message: string, http_status: ?int}
     */
    public function testConnection(PaymentGateway $gateway, string $mode): array;

    /**
     * Initiates a checkout session with the provider (or returns manual transfer instructions).
     *
     * @param  array{return_url: string, webhook_url: string}  $urls
     * @return array{
     *   checkout_url: ?string,
     *   snap_token: ?string,
     *   provider_reference: ?string,
     *   expires_at: ?Carbon,
     *   summary: array<string, mixed>,
     *   is_manual: bool,
     *   manual_details: ?array<string, mixed>
     * }
     */
    public function createCheckout(
        PaymentGateway $gateway,
        ClientPaymentTerm $term,
        ClientPaymentTransaction $tx,
        array $urls,
    ): array;

    /**
     * Cryptographically verifies webhook signature and parses normalized transaction attributes.
     *
     * @return array{
     *   signature_valid: bool,
     *   order_id: ?string,
     *   status: string,
     *   amount: ?int,
     *   currency: string,
     *   channel: ?string,
     *   provider_reference: ?string,
     *   mode: ?string,
     *   event_type: ?string,
     *   sanitized_payload: array<string, mixed>,
     *   error: ?string
     * }
     */
    public function verifyAndParseWebhook(PaymentGateway $gateway, Request $request): array;
}
