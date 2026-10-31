<?php

namespace App\Models;

class Page extends BusinessModel
{
    public function translations()
    {
        return $this->hasMany(PageTranslation::class);
    }
}
