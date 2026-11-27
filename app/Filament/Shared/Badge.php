<?php

namespace App\Filament\Shared;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

final class Badge
{
    public static function tone(?string $tone): string
    {
        return in_array($tone, ['gray', 'primary', 'success', 'warning', 'danger', 'info'], true) ? $tone : 'gray';
    }

    public static function render(mixed $label, ?string $tone = 'gray', ?string $icon = null): Htmlable
    {
        return new HtmlString(view('components.ui.badge', ['label' => (string) $label, 'tone' => self::tone($tone), 'icon' => $icon])->render());
    }
}
