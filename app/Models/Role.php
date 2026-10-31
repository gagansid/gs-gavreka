<?php

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Role extends \Spatie\Permission\Models\Role
{
    use HasAudit, HasUuids, SoftDeletes;

    protected static function booted(): void
    {
        static::updating(function ($role) {
            if ($role->getOriginal('name') === 'Owner' && $role->isDirty('name')) {
                throw ValidationException::withMessages(['role' => __('workflow.owner_rename')]);
            }
        });
        static::deleting(function ($role) {
            if ($role->name === 'Owner') {
                throw ValidationException::withMessages(['role' => __('workflow.owner_delete')]);
            }
        });
    }
}
