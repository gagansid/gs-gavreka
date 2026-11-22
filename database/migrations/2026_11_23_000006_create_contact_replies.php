<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/** Reply history for contact messages and the messages.reply permission (Owner, Admin). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_replies', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('contact_message_id')->constrained('contact_messages')->restrictOnDelete();
            $t->string('subject', 200);
            $t->text('body');
            $t->boolean('delivered')->default(false);
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            foreach (['created_by', 'updated_by', 'deleted_by'] as $key) {
                $t->foreignUuid($key)->nullable()->constrained('users')->nullOnDelete();
            }
            $t->softDeletes();
        });
        $permission = Permission::firstOrCreate(['name' => 'messages.reply', 'guard_name' => 'web']);
        foreach (Role::whereIn('name', ['Owner', 'Admin'])->get() as $role) {
            if (! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
                activity('gavreka')->performedOn($role)->event('relations_updated')
                    ->withProperties(['added_permissions' => ['messages.reply']])->log('Contact reply permission added');
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_replies');
    }
};
