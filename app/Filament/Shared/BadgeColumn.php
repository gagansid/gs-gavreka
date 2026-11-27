<?php

namespace App\Filament\Shared;

use Closure;
use Filament\Tables\Columns\TextColumn;

/**
 * Table column rendered with the shared badge library. Use badgeLabel() to change the text;
 * formatStateUsing() is reserved for the badge markup itself.
 */
class BadgeColumn extends TextColumn
{
    protected ?Closure $badgeLabelUsing = null;

    protected ?Closure $badgeIconUsing = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Multiple values render as a wrapped row of badges (no comma separators).
        $this->listWithLineBreaks()->extraAttributes(['class' => 'gv-badge-list'], merge: true);
        $this->formatStateUsing(function ($state) {
            $label = $this->badgeLabelUsing ? $this->evaluate($this->badgeLabelUsing, ['state' => $state]) : $state;
            $icon = $this->badgeIconUsing ? $this->evaluate($this->badgeIconUsing, ['state' => $state]) : null;

            return Badge::render($label, $this->getColor($state), is_string($icon) && $icon !== '' ? $icon : null);
        });
    }

    public function badgeLabel(?Closure $callback): static
    {
        $this->badgeLabelUsing = $callback;

        return $this;
    }

    public function badgeIcon(?Closure $callback): static
    {
        $this->badgeIconUsing = $callback;

        return $this;
    }
}
