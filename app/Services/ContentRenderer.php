<?php

namespace App\Services;

use Illuminate\Support\Str;

class ContentRenderer
{
    public static function render(?string $text): string
    {
        return Str::markdown($text ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
