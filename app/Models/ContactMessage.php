<?php

namespace App\Models;

class ContactMessage extends BusinessModel
{
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
