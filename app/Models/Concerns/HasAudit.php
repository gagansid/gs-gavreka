<?php

namespace App\Models\Concerns;

use App\Observers\AuditObserver;

trait HasAudit
{
    public array $auditBeforeDelete = [];

    public array $auditBeforeRestore = [];

    protected static function bootHasAudit(): void
    {
        static::observe(AuditObserver::class);
    }
}
