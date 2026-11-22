<?php

namespace App\Models;

class ContactStatus extends BusinessModel
{
    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    public function getLabelAttribute(): string
    {
        return $this->name[app()->getLocale()] ?? $this->code;
    }
}
