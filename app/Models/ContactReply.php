<?php

namespace App\Models;

class ContactReply extends BusinessModel
{
    protected function casts(): array
    {
        return ['delivered' => 'boolean', 'sent_at' => 'datetime'];
    }

    public function message()
    {
        return $this->belongsTo(ContactMessage::class, 'contact_message_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
