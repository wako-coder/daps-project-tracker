<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    /** The owner and admins manage members, projects, budgets and settings. */
    public function manage(User $user, Organization $organization): bool
    {
        return (bool) $user->roleIn($organization)?->canManage();
    }

    /** Everyone except viewers can change tasks. */
    public function write(User $user, Organization $organization): bool
    {
        return (bool) $user->roleIn($organization)?->canWrite();
    }

    /** Only the owner transfers ownership or deletes the organization. */
    public function own(User $user, Organization $organization): bool
    {
        return $user->roleIn($organization) === Role::Owner;
    }
}
