<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Technical atomic counter row for universal document numbering.
 * Intentionally excludes soft deletes so (scope_key, period_key) uniqueness is strictly enforced at DB level.
 */
class DocumentSequence extends Model
{
    use HasUuids;

    protected $table = 'document_sequences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
