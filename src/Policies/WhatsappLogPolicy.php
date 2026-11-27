<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Policies;

use Illuminate\Database\Eloquent\Model;

/** The message log is read-only. */
class WhatsappLogPolicy extends PermissionPolicy
{
    protected string $key = 'WhatsappLog';

    public function create($user): bool { return false; }
    public function update($user, Model $model): bool { return false; }
    public function delete($user, Model $model): bool { return false; }
    public function restore($user, Model $model): bool { return false; }
    public function forceDelete($user, Model $model): bool { return false; }
}
