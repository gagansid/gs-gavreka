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

    protected function setUp(): void
    {
        parent::setUp();
        // Multiple values render as a wrapped row of badges (no comma separators).
        $this->listWithLineBreaks()->extraAttributes(['class' => 'gv-badge-list'], merge: true);
        $this->formatStateUsing(function ($state) {
            $label = $this->badgeLabelUsing ? $this->evaluate($this->badgeLabelUsing, ['state' => $state]) : $state;

            return Badge::render($label, $this->getColor($state));
        });
    }

    public function badgeLabel(?Closure $callback): static
    {
        $this->badgeLabelUsing = $callback;

        return $this;
    }
}
