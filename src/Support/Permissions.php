<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Support;

use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** Permission names used by the package, and their creation with spatie/laravel-permission. */
class Permissions
{
    public const RESOURCES = [
        'WhatsappLog' => ['viewAny', 'view'],
        'WhatsappConversation' => ['viewAny', 'view', 'update', 'delete', 'restore', 'forceDelete'],
        'Contact' => ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'forceDelete'],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        $names = [WhatsApp::permission('send'), WhatsApp::permission('diagnostics')];
        foreach (static::RESOURCES as $model => $abilities) {
            foreach ($abilities as $ability) {
                $names[] = $ability.$model;
            }
        }

        return $names;
    }

    /** findOrCreate every permission; roles holding config('whatsapp.permissions.grant_to_roles_with') get them. */
    public static function sync(): void
    {
        $guard = config('auth.defaults.guard', 'web');
        $permissionClass = config('permission.models.permission', \Spatie\Permission\Models\Permission::class);
        foreach (static::all() as $name) {
            $permissionClass::findOrCreate($name, $guard);
        }

        if ($with = config('whatsapp.permissions.grant_to_roles_with')) {
            $roleClass = config('permission.models.role', \Spatie\Permission\Models\Role::class);
            $roleClass::query()->whereHas('permissions', fn ($q) => $q->where('name', $with))
                ->get()->each(fn ($role) => $role->givePermissionTo(static::all()));
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
