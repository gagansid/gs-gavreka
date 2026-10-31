<?php

namespace App\Models;

class PublicationStatusTransition extends BusinessModel
{
    public function fromStatus()
    {
        return $this->belongsTo(PublicationStatus::class, 'from_status_id');
    }

    public function toStatus()
    {
        return $this->belongsTo(PublicationStatus::class, 'to_status_id');
    }
}
