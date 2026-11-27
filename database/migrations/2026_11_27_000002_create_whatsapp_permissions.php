<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MPhpMaster\NovaSanadwaWhatsApp\Support\Permissions;

/** With spatie/laravel-permission: create the package permissions (existing ones and role grants are kept). */
return new class extends Migration
{
    public function up(): void
    {
        if (class_exists(\Spatie\Permission\Models\Permission::class) && Schema::hasTable(config('permission.table_names.permissions', 'permissions'))) {
            Permissions::sync();
        }
    }

    public function down(): void
    {
        // Permissions stay: roles may hold them.
    }
};
