<?php

namespace App\Models;

class Media extends BusinessModel
{
    protected $table = 'media';

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
