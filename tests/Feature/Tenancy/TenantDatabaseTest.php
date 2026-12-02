<?php

namespace Tests\Feature\Tenancy;

use App\Models\Invitation;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Proves the tenant boundary inside PostgreSQL itself.
 *
 * TenantIsolationTest shows the application refuses cross-tenant requests.
 * These tests skip the application: they send raw queries, with no model
 * scope and no route checks, and show the database still refuses.
 */
class TenantDatabaseTest extends TestCase
{
    use RefreshDatabase;

    /** Tables with an organization_id that are deliberately not under row-level security. */
    private const UNPROTECTED = [];

    private Organization $entoto;

    private Organization $other;

    private User $entotoAdmin;

    private User $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entotoAdmin = User::factory()->create();
        $this->entoto = $this->organizationWith($this->entotoAdmin);
        $this->otherAdmin = User::factory()->create();
        $this->other = $this->organizationWith($this->otherAdmin);

        foreach ([$this->entoto, $this->other] as $organization) {
            $project = Project::factory()->for($organization)->create();
            Task::factory()->for($project)->count(2)->create();
            $organization->invitations()->create([
                'email' => "invitee{$organization->id}@example.com",
                'role' => 'member',
                'token_hash' => Invitation::hashToken("token-{$organization->id}"),
                'expires_at' => now()->addDay(),
            ]);
        }
    }

    public function test_the_application_connects_as_a_role_that_row_level_security_applies_to(): void
    {
        $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

        $this->assertFalse($role->rolsuper, 'The application role must not be a superuser: superusers skip every policy.');
        $this->assertFalse($role->rolbypassrls, 'The application role must not have BYPASSRLS.');
    }

    /** A guard against the easiest mistake: adding a tenant table and forgetting its policy. */
    public function test_every_table_with_an_organization_id_is_under_forced_row_level_security(): void
    {
        $tables = DB::select("
            select c.relname as name, c.relrowsecurity as enabled, c.relforcerowsecurity as forced,
                   exists (select 1 from pg_policy p where p.polrelid = c.oid and p.polname = 'tenant_isolation') as has_policy
            from pg_class c
            join pg_namespace n on n.oid = c.relnamespace and n.nspname = current_schema()
            join pg_attribute a on a.attrelid = c.oid and a.attname = 'organization_id' and not a.attisdropped
            where c.relkind = 'r'
        ");

        $this->assertNotEmpty($tables);

        foreach ($tables as $table) {
            if (in_array($table->name, self::UNPROTECTED, true)) {
                continue;
            }

            $this->assertTrue($table->enabled, "{$table->name} has no row-level security");
            $this->assertTrue($table->forced, "{$table->name} does not force row-level security on its owner");
            $this->assertTrue($table->has_policy, "{$table->name} has no tenant_isolation policy");
        }
    }

    public function test_with_no_tenant_set_raw_queries_see_no_tenant_rows(): void
    {
        Tenant::clear();

        foreach (['projects', 'tasks', 'invitations', 'organization_user'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} leaked rows with no tenant set");
        }
    }

    public function test_raw_queries_see_only_the_current_organizations_rows(): void
    {
        Tenant::set($this->entoto);

        foreach (['projects' => 1, 'tasks' => 2, 'invitations' => 1, 'organization_user' => 1] as $table => $expected) {
            $this->assertSame($expected, DB::table($table)->count(), $table);
            $this->assertSame([$this->entoto->id], DB::table($table)->distinct()->pluck('organization_id')->all(), $table);
        }

        // Asking for the other organization by id changes nothing.
        $this->assertSame(0, DB::table('projects')->where('organization_id', $this->other->id)->count());
        $this->assertSame(0, DB::table('tasks')->where('organization_id', $this->other->id)->count());
    }

    public function test_raw_writes_cannot_touch_another_organizations_rows(): void
    {
        Tenant::set($this->entoto);

        $this->assertSame(0, DB::table('projects')->where('organization_id', $this->other->id)->update(['name' => 'Hijacked']));
        $this->assertSame(0, DB::table('tasks')->where('organization_id', $this->other->id)->delete());
        $this->assertSame(0, DB::table('organization_user')->where('organization_id', $this->other->id)->delete());

        Tenant::enableBypass();

        $this->assertSame(0, DB::table('projects')->where('name', 'Hijacked')->count());
        $this->assertSame(2, DB::table('tasks')->where('organization_id', $this->other->id)->count());
        $this->assertSame(1, DB::table('organization_user')->where('organization_id', $this->other->id)->count());
    }

    public function test_a_row_cannot_be_inserted_into_another_organization(): void
    {
        Tenant::set($this->entoto);

        $this->assertRefused(fn () => DB::table('projects')->insert([
            'organization_id' => $this->other->id,
            'name' => 'Planted',
            'budget_santim' => 0,
        ]));

        // Nor can a member be added to an organization that is not the current one.
        $this->assertRefused(fn () => DB::table('organization_user')->insert([
            'organization_id' => $this->other->id,
            'user_id' => $this->entotoAdmin->id,
            'role' => 'admin',
        ]));

        // Nor can an existing row be moved out to another organization.
        $this->assertRefused(fn () => DB::table('projects')->update(['organization_id' => $this->other->id]));
    }

    public function test_a_user_can_read_their_own_memberships_but_not_other_peoples(): void
    {
        $this->addMember($this->other, $this->entotoAdmin);

        Tenant::set(null, $this->entotoAdmin->id);

        $memberships = DB::table('organization_user')->get();

        $this->assertCount(2, $memberships);
        $this->assertSame([$this->entotoAdmin->id], $memberships->pluck('user_id')->unique()->all());
    }

    public function test_a_task_always_has_its_projects_organization(): void
    {
        $project = $this->entoto->projects()->first();

        $this->assertSame($this->entoto->id, $project->tasks()->create(['title' => 'New', 'estimated_cost_santim' => 0])->organization_id);

        $this->assertRefused(fn () => DB::table('tasks')->insert([
            'organization_id' => $this->other->id,
            'project_id' => $project->id,
            'number' => 999,
            'title' => 'Mismatched',
            'estimated_cost_santim' => 0,
        ]));
    }

    public function test_models_add_the_organization_to_their_own_queries_as_well(): void
    {
        $sql = Tenant::run($this->entoto, fn () => [Project::query()->toSql(), Task::query()->toSql(), Invitation::query()->toSql()]);

        foreach ($sql as $query) {
            $this->assertStringContainsString('"organization_id" = ?', $query);
        }

        $this->assertSame(1, Tenant::run($this->entoto, fn () => Project::count()));
        $this->assertSame(2, Project::count(), 'Outside Tenant::run the test bypass is back.');
    }

    public function test_a_request_sets_the_tenant_and_puts_the_previous_context_back(): void
    {
        $this->assertTrue(Tenant::bypassing());

        $this->actingAs($this->entotoAdmin)->get("/orgs/{$this->entoto->id}")->assertOk();

        $this->assertTrue(Tenant::bypassing());
        $this->assertNull(Tenant::id());
        $this->assertSame('on', DB::selectOne("select current_setting('app.tenant_bypass', true) as value")->value);
    }

    public function test_the_organization_list_counts_each_of_the_users_organizations_and_no_others(): void
    {
        $this->addMember($this->other, $this->entotoAdmin);
        $third = $this->organizationWith(User::factory()->create());
        Project::factory()->for($third)->count(3)->create();

        $response = $this->actingAs($this->entotoAdmin)->get('/orgs')->assertOk();

        $listed = $response->viewData('organizations');

        $this->assertEqualsCanonicalizing([$this->entoto->id, $this->other->id], $listed->modelKeys());
        $this->assertSame([1, 1], $listed->pluck('projects_count')->all());
        $this->assertSame(2, $listed->firstWhere('id', $this->other->id)->users_count);
        $response->assertDontSee($third->name);
    }

    /** Run a statement that must fail, inside a savepoint so the test's transaction survives. */
    private function assertRefused(callable $statement): void
    {
        try {
            DB::transaction($statement);
        } catch (QueryException $exception) {
            $this->assertContains($exception->getCode(), ['42501', '23503'], $exception->getMessage());

            return;
        }

        $this->fail('The database accepted a statement it should have refused.');
    }
}
