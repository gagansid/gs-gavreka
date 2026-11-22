<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only technical telemetry; no business audit or soft delete. */
class WebsiteVisit extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['ip_address', 'ip_hash', 'visitor_hash', 'counted_key', 'user_agent'];

    protected function casts(): array
    {
        return ['visited_at' => 'immutable_datetime', 'ip_address' => 'encrypted', 'is_counted' => 'boolean', 'is_bot' => 'boolean', 'is_local' => 'boolean'];
    }
}
