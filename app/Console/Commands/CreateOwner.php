<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RelationAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateOwner extends Command
{
    protected $signature = 'gavreka:create-owner {--name=} {--email=}';

    protected $aliases = ['core:create-owner'];

    protected $description = 'Create an owner account interactively (no default password)';

    public function handle(): int
    {
        $data = ['name' => $this->option('name') ?: $this->ask('Name'), 'email' => $this->option('email') ?: $this->ask('Email'), 'password' => $this->secret('Password (minimum 12 characters)')];
        $v = Validator::make($data, ['name' => 'required|string|max:255', 'email' => 'required|email|unique:users,email', 'password' => ['required', 'string', 'min:12', Password::default()]]);
        if ($v->fails()) {
            $this->error($v->errors()->first());

            return self::FAILURE;
        }
        $this->call('db:seed', ['--class' => 'AccessSeeder', '--force' => true]);
        DB::transaction(function () use ($data) {
            $u = User::create($data);
            $u->assignRole('Owner');
            RelationAudit::record($u, []);
        });
        $this->info('Owner created. Login at /admin/login.');

        return self::SUCCESS;
    }
}
