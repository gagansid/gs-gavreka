<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('client_projects', 'tax_mode')) {
            Schema::table('client_projects', function (Blueprint $table): void {
                $table->string('tax_mode', 16)->default('exclude')->after('tax_percent');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('client_projects', 'tax_mode')) {
            Schema::table('client_projects', function (Blueprint $table): void {
                $table->dropColumn('tax_mode');
            });
        }
    }
};
