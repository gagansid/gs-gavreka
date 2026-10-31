<?php

namespace App\Filament\Shared;

use Filament\Tables\Columns\TextColumn;

class BadgeColumn extends TextColumn
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->formatStateUsing(fn ($state, $record) => Badge::render($state, $this->getColor($state)));
    }
}
