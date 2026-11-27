<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Policies;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * "{ability}{Key}" permissions (viewAnyContact, updateWhatsappConversation...). With spatie/laravel-permission the
 * user's permissions are checked; otherwise a Gate ability of that name. Super-admins pass through Gate::before.
 */
abstract class PermissionPolicy
{
    protected string $key;

    protected function allowed($user, string $ability): bool
    {
        if (($user->is_active ?? true) === false) {
            return false;
        }
        $name = $ability.$this->key;
        if (method_exists($user, 'hasPermissionTo')) {
            try {
                return (bool) $user->hasPermissionTo($name);
            } catch (\Throwable) {
                return false; // permission not created yet
            }
        }

        return Gate::forUser($user)->has($name) && Gate::forUser($user)->check($name);
    }

    public function viewAny($user): bool { return $this->allowed($user, 'viewAny'); }
    public function view($user, Model $model): bool { return $this->allowed($user, 'view'); }
    public function create($user): bool { return $this->allowed($user, 'create'); }
    public function update($user, Model $model): bool { return $this->allowed($user, 'update'); }
    public function delete($user, Model $model): bool { return $this->allowed($user, 'delete'); }
    public function restore($user, Model $model): bool { return $this->allowed($user, 'restore'); }
    public function forceDelete($user, Model $model): bool { return $this->allowed($user, 'forceDelete'); }
}
