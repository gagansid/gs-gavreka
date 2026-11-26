<?php

namespace App\Models;

use App\Services\Payments\PaymentGatewayRegistry;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentGateway extends BusinessModel
{
    public const MODE_SANDBOX = 'sandbox';

    public const MODE_PRODUCTION = 'production';

    public const MODES = [
        self::MODE_SANDBOX,
        self::MODE_PRODUCTION,
    ];

    public const DRIVER_MIDTRANS = 'midtrans';

    public const DRIVER_XENDIT = 'xendit';

    public const DRIVER_TRIPAY = 'tripay';

    public const DRIVER_DUITKU = 'duitku';

    public const DRIVER_MANUAL = 'manual_transfer';

    public const DRIVERS = [
        self::DRIVER_MIDTRANS,
        self::DRIVER_XENDIT,
        self::DRIVER_TRIPAY,
        self::DRIVER_DUITKU,
        self::DRIVER_MANUAL,
    ];

    public const CHANNELS = [
        'qris',
        'va',
        'ewallet',
        'card',
        'retail',
        'bank_transfer',
    ];

    public const SECRET_COLUMNS = [
        'sandbox_server_key',
        'sandbox_webhook_secret',
        'production_server_key',
        'production_webhook_secret',
    ];

    /** Never expose encrypted credentials when serialized or hydrated into Livewire state. */
    protected $hidden = [
        'sandbox_server_key',
        'sandbox_webhook_secret',
        'sandbox_extra_config',
        'production_server_key',
        'production_webhook_secret',
        'production_extra_config',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
            'supported_currencies' => 'array',
            'enabled_channels' => 'array',
            'sandbox_server_key' => 'encrypted',
            'sandbox_webhook_secret' => 'encrypted',
            'sandbox_extra_config' => 'encrypted:array',
            'production_server_key' => 'encrypted',
            'production_webhook_secret' => 'encrypted',
            'production_extra_config' => 'encrypted:array',
            'last_tested_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $gateway): void {
            $gateway->code = Str::lower(trim((string) $gateway->code));
            if ($gateway->code === '' || ! preg_match('/^[a-z0-9][a-z0-9_-]{1,59}$/', $gateway->code)) {
                throw ValidationException::withMessages([
                    'code' => __('client.gateway_code_invalid'),
                ]);
            }

            if (! in_array($gateway->driver, self::DRIVERS, true)) {
                throw ValidationException::withMessages([
                    'driver' => __('client.gateway_driver_invalid'),
                ]);
            }

            if (! in_array($gateway->mode, self::MODES, true)) {
                $gateway->mode = self::MODE_SANDBOX;
            }

            $currencies = array_values(array_unique(array_filter(
                array_map(fn (mixed $c): string => Money::normalizeCurrency((string) $c), (array) ($gateway->supported_currencies ?? [])),
            )));
            $gateway->supported_currencies = $currencies !== [] ? $currencies : ['IDR'];

            // Guard: prevent activating a gateway when required credentials for its active mode are incomplete.
            if ((bool) $gateway->is_active) {
                $missing = $gateway->missingCredentialsFor($gateway->mode);
                if ($missing !== []) {
                    $errors = [];
                    foreach ($missing as $fieldKey) {
                        $errors[$fieldKey] = $gateway->mode === self::MODE_PRODUCTION
                            ? __('client.gateway_production_credentials_required')
                            : __('client.gateway_sandbox_credentials_required');
                    }
                    $errors['is_active'] = $gateway->mode === self::MODE_PRODUCTION
                        ? __('client.gateway_cannot_activate_production_incomplete')
                        : __('client.gateway_cannot_activate_sandbox_incomplete');

                    throw ValidationException::withMessages($errors);
                }
            }
        });

        static::saved(function (self $gateway): void {
            if ($gateway->is_default && ! $gateway->trashed()) {
                static::query()
                    ->whereKeyNot($gateway->getKey())
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });

        static::deleting(function (self $gateway): void {
            if ($gateway->isForceDeleting()) {
                $inTransactions = Schema::hasTable('client_payment_transactions')
                    && DB::table('client_payment_transactions')->where('payment_gateway_id', $gateway->id)->exists();
                $inTerms = Schema::hasTable('client_payment_terms')
                    && DB::table('client_payment_terms')->where('payment_gateway_id', $gateway->id)->exists();
                $inSubmissions = Schema::hasTable('client_payment_submissions')
                    && DB::table('client_payment_submissions')->where('payment_gateway_id', $gateway->id)->exists();

                if ($inTransactions || $inTerms || $inSubmissions) {
                    throw ValidationException::withMessages([
                        'gateway' => __('client.gateway_in_use_force_delete'),
                    ]);
                }
            }
        });
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ClientPaymentTransaction::class, 'payment_gateway_id');
    }

    public function terms(): HasMany
    {
        return $this->hasMany(ClientPaymentTerm::class, 'payment_gateway_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ClientPaymentSubmission::class, 'payment_gateway_id');
    }

    public function webhookLogs(): HasMany
    {
        return $this->hasMany(ClientPaymentWebhookLog::class, 'payment_gateway_id')
            ->latest('received_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function getLabelAttribute(): string
    {
        return (string) ($this->name[app()->getLocale()] ?? $this->name['id'] ?? $this->name['en'] ?? $this->code);
    }

    public function getDescriptionTextAttribute(): ?string
    {
        $desc = $this->description[app()->getLocale()] ?? $this->description['id'] ?? $this->description['en'] ?? null;

        return filled($desc) ? (string) $desc : null;
    }

    public function isProduction(): bool
    {
        return $this->mode === self::MODE_PRODUCTION;
    }

    public function isSandbox(): bool
    {
        return $this->mode !== self::MODE_PRODUCTION;
    }

    public function isManual(): bool
    {
        return $this->driver === self::DRIVER_MANUAL;
    }

    public function supportsCurrency(string $currency): bool
    {
        $normalized = Money::normalizeCurrency($currency);
        $supported = array_map(
            fn (mixed $c): string => Money::normalizeCurrency((string) $c),
            (array) ($this->supported_currencies ?: ['IDR']),
        );

        return in_array($normalized, $supported, true);
    }

    /**
     * @return array{merchant_id: ?string, client_key: ?string, server_key: ?string, webhook_secret: ?string, extra_config: array<string, mixed>}
     */
    public function credentialsFor(string $mode): array
    {
        $prefix = $mode === self::MODE_PRODUCTION ? 'production' : 'sandbox';

        return [
            'merchant_id' => filled($this->{$prefix.'_merchant_id'}) ? trim((string) $this->{$prefix.'_merchant_id'}) : null,
            'client_key' => filled($this->{$prefix.'_client_key'}) ? trim((string) $this->{$prefix.'_client_key'}) : null,
            'server_key' => filled($this->{$prefix.'_server_key'}) ? trim((string) $this->{$prefix.'_server_key'}) : null,
            'webhook_secret' => filled($this->{$prefix.'_webhook_secret'}) ? trim((string) $this->{$prefix.'_webhook_secret'}) : null,
            'extra_config' => is_array($this->{$prefix.'_extra_config'}) ? $this->{$prefix.'_extra_config'} : [],
        ];
    }

    public function hasStoredSecret(string $column): bool
    {
        if (! in_array($column, self::SECRET_COLUMNS, true)) {
            return false;
        }

        return filled($this->getRawOriginal($column)) || filled($this->{$column});
    }

    /** @return list<string> */
    public function missingCredentialsFor(string $mode): array
    {
        $driver = app(PaymentGatewayRegistry::class)->driver($this->driver);
        $required = $driver->requiredFieldsFor($mode);
        $missing = [];

        foreach ($required as $field) {
            if (str_contains($field, '.')) {
                [$column, $subKey] = explode('.', $field, 2);
                $bag = is_array($this->{$column}) ? $this->{$column} : [];
                if (blank($bag[$subKey] ?? null)) {
                    $missing[] = $field;
                }
            } elseif (blank($this->{$field})) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    public function hasRequiredCredentialsFor(string $mode): bool
    {
        return $this->missingCredentialsFor($mode) === [];
    }

    public function webhookUrl(): string
    {
        return route('payments.webhook', ['gateway' => $this->code]);
    }

    /**
     * Manual bank transfer display info for the currently active mode (falls back to production config).
     *
     * @return array{bank_name: string, account_number: string, account_holder: string, instructions: string}
     */
    public function manualTransferDetails(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $prod = is_array($this->production_extra_config) ? $this->production_extra_config : [];
        $sand = is_array($this->sandbox_extra_config) ? $this->sandbox_extra_config : [];
        $source = $this->isSandbox() && filled($sand['bank_name'] ?? null) ? $sand : $prod;

        $instructions = (string) ($source['instructions_'.$locale]
            ?? $source['instructions_id']
            ?? $source['instructions_en']
            ?? '');

        return [
            'bank_name' => (string) ($source['bank_name'] ?? ''),
            'account_number' => (string) ($source['account_number'] ?? ''),
            'account_holder' => (string) ($source['account_holder'] ?? ''),
            'instructions' => $instructions,
        ];
    }
}
