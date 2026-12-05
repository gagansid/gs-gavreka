<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configurable outbound email sender profile optionally linked to a staff User,
 * supporting either the global SiteSettings SMTP server or per-account encrypted SMTP credentials.
 */
class MailSenderAccount extends BusinessModel
{
    /** @var list<string> */
    protected $hidden = ['smtp_password'];

    public const PURPOSES = [
        'general',
        'contact_reply',
        'client_project',
        'billing',
        'invitation',
        'verification',
        'error_alert',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $account): void {
            if ($account->is_default && $account->is_active && ! $account->trashed()) {
                static::query()
                    ->where('id', '!=', $account->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'use_custom_smtp' => 'boolean',
            'smtp_port' => 'integer',
            'smtp_password' => 'encrypted',
            'purposes' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function hasValidCustomSmtp(): bool
    {
        return $this->use_custom_smtp && filled(trim((string) $this->smtp_host));
    }

    public function displayLabel(): string
    {
        $owner = $this->user?->name;
        $mode = $this->use_custom_smtp ? __('mail_senders.smtp_custom_short') : __('mail_senders.smtp_global_short');
        $identity = $owner && ! str_contains(strtolower($this->name), strtolower($owner))
            ? "{$this->name} ({$owner})"
            : $this->name;

        return sprintf('%s <%s> · %s', $identity, $this->from_address, $mode);
    }
}
