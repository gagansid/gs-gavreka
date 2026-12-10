<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class Initialize extends Command
{
    protected $signature = 'gavreka:initialize';

    protected $aliases = ['core:initialize'];

    protected $description = 'Initialize a new installation without replacing an existing encryption key';

    public function handle(): int
    {
        if (blank(config('app.key'))) {
            $this->call('key:generate');
        } else {
            $this->info('Existing APP_KEY retained.');
        }

        return self::SUCCESS;
    }
}
