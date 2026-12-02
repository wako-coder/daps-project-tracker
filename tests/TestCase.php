<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Test set-up code creates rows for several organizations at once, so it
     * runs with the tenant bypass on. Requests made by a test do not: the
     * SetTenantContext middleware replaces the context for the length of each
     * request, exactly as in production, and puts this one back afterwards.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Pages are rendered without the compiled CSS and JavaScript.
        $this->withoutVite();

        Tenant::enableBypass();
    }

    /** Create an organization and attach the given users to it with the given roles. */
    protected function organizationWith(User ...$admins): Organization
    {
        $organization = Organization::factory()->create();

        foreach ($admins as $admin) {
            $this->addMember($organization, $admin, Role::Admin);
        }

        return $organization;
    }

    /** Put an organization on a paid plan (or back on Free) for a test. */
    protected function onPlan(Organization $organization, string $plan, ?\DateTimeInterface $until = null): Organization
    {
        Subscription::updateOrCreate(
            ['organization_id' => $organization->id],
            $plan === 'free'
                ? ['plan' => 'free', 'status' => 'canceled', 'trial_ends_at' => null, 'current_period_end' => null]
                : ['plan' => $plan, 'status' => 'active', 'trial_ends_at' => null, 'current_period_start' => now(), 'current_period_end' => $until ?? now()->addMonth()],
        );

        return $organization;
    }

    protected function addMember(Organization $organization, User $user, Role $role = Role::Member): User
    {
        $organization->users()->attach($user, ['role' => $role->value]);

        return $user;
    }
}
