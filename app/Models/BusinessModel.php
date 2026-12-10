<?php

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

abstract class BusinessModel extends Model
{
    use HasAudit, HasUuids, SoftDeletes;

    protected $guarded = ['id', 'created_by', 'updated_by', 'deleted_by', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * Optional CRUD permission prefix (e.g. 'invoices' -> 'invoices.view', 'invoices.create', ...).
     * Returning null falls back to RecordPolicy::prefix() defaults.
     */
    public static function permissionPrefix(): ?string
    {
        return null;
    }

    /**
     * Whether soft-deleted rows of this model participate in manual Trash retention (`gavreka:prune-trash`).
     */
    public static function participatesInTrashRetention(): bool
    {
        return true;
    }

    /**
     * Lower values are pruned earlier during Trash retention (child records < 50, domain records = 50, masters > 50).
     */
    public static function trashRetentionPriority(): int
    {
        return 50;
    }
}
