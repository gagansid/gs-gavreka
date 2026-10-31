<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('bio')->nullable();
            foreach (['avatar', 'website', 'github', 'linkedin'] as $name) {
                $t->string($name)->nullable();
            }$t->text('app_authentication_secret')->nullable();
            $t->text('app_authentication_recovery_codes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['bio', 'avatar', 'website', 'github', 'linkedin', 'app_authentication_secret', 'app_authentication_recovery_codes']));
    }
};
