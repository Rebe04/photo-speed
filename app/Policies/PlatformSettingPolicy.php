<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\PlatformSetting;
use App\Models\User;

/**
 * La configuración global (comisiones) la maneja el admin.
 */
class PlatformSettingPolicy
{
    public function view(User $user, PlatformSetting $settings): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function update(User $user, PlatformSetting $settings): bool
    {
        return $user->hasRole(Role::Admin);
    }
}
