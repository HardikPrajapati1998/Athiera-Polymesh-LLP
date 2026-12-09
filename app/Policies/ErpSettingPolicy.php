<?php

namespace App\Policies;

use App\Models\ErpSetting;
use App\Models\User;

class ErpSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('core.settings.view');
    }

    public function manageSettings(User $user, ?ErpSetting $setting = null): bool
    {
        return $user->hasPermissionTo('core.settings.manage');
    }
}
