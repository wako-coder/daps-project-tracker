<?php

namespace Tests\Feature\Organizations;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Budget\Budget;
use App\Support\Budget\BudgetFigures;
use App\Support\Organizations\Onboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The public pages and a new organization's first steps. */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_sees_the_public_page_with_plans_and_the_legal_texts(): void
    {
        config(['plans.plans.team.price_santim' => 1_500_00]);

        $this->get('/')->assertOk()
            ->assertSee('Know where every birr of a project has gone')
            ->assertSee('Start a free trial')
            ->assertSee('ETB 1,500.00')
            ->assertSee('ETB 4,500.00')
            // A shared link shows a picture and a summary.
            ->assertSee('<meta property="og:image" content="'.asset('images/landing/share.jpg').'">', false)
            ->assertSee('<meta name="description" content="Plan the work', false);

        // The pictures the page shows are in the repository.
        foreach (['overview', 'budget', 'timeline', 'expenses', 'share'] as $picture) {
            $this->assertFileExists(public_path("images/landing/{$picture}.jpg"));
        }

        $this->get('/terms')->assertOk()->assertSee('Terms of service')->assertSee('not yet been reviewed by a lawyer');
        $this->get('/privacy')->assertOk()->assertSee('Privacy policy')->assertSee('What we keep');

        $this->withSession(['locale' => 'am'])->get('/')->assertOk()->assertSee('ነጻ ሙከራ ጀምር');
    }

    public function test_a_signed_in_user_goes_straight_to_their_organizations(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/orgs');
    }

    public function test_a_new_organization_can_start_with_a_sample_project_made_by_the_real_rules(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/orgs', ['name' => 'Abay Consulting', 'sample' => '1'])->assertRedirect();

        $organization = Organization::where('name', 'Abay Consulting')->sole();
        $project = $organization->projects()->sole();

        $this->assertSame(Onboarding::SAMPLE_NAME, $project->name);
        $this->assertSame(3, $project->tasks()->count());

        // The budget is by category and adds up; one expense is approved, one is a draft.
        $figures = BudgetFigures::forProject($project);
        $this->assertSame([500_000_00, 950_00, 0], [$figures->budget, $figures->actual, $figures->pending]);
        $this->assertSame(500_000_00, (int) $project->budgetLines()->sum('amount_santim'));
        $this->assertSame(2, $project->fresh()->budget_version);
        $this->assertEqualsCanonicalizing(
            [ExpenseStatus::Approved, ExpenseStatus::Draft],
            Expense::where('project_id', $project->id)->get()->pluck('status')->all(),
        );

        // The only approver approved their own expense, and the audit log says so.
        $this->assertTrue(AuditEvent::where('organization_id', $organization->id)->where('action', 'expense.approved')->sole()->changes['self_approved']);

        // Every screen opens on it.
        foreach (['', '/dashboard', "/projects/{$project->id}", "/projects/{$project->id}/budget", "/projects/{$project->id}/board", '/expenses', '/reports'] as $path) {
            $this->get("/orgs/{$organization->id}{$path}")->assertOk();
        }
    }

    public function test_without_the_tick_no_sample_project_is_made(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/orgs', ['name' => 'Plain', 'sample' => '0'])->assertRedirect();
        $this->actingAs($user)->post('/orgs', ['name' => 'Plain Two'])->assertRedirect();

        $this->assertSame(0, Project::count());
    }

    public function test_the_getting_started_list_follows_what_has_really_been_done(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post('/orgs', ['name' => 'Abay Consulting', 'sample' => '1']);
        $organization = Organization::sole();
        $done = fn () => collect(Onboarding::checklist($organization))->pluck('done', 'key')->all();

        // The sample project does not count as the organization's own work.
        $this->assertSame(['invite' => false, 'project' => false, 'budget' => false, 'expense' => false], $done());
        $this->get("/orgs/{$organization->id}/dashboard")->assertOk()->assertSee('Getting started')->assertSee('Invite a colleague');

        $this->addMember($organization, User::factory()->create());
        $project = Project::factory()->for($organization)->create(['budget_santim' => 100_000_00]);
        $this->assertSame(['invite' => true, 'project' => true, 'budget' => false, 'expense' => false], $done());

        Budget::revise($project, [$organization->budgetCategories()->first()->id => 100_000_00], 'By category');
        Expense::factory()->for($project)->create();
        $this->assertSame(['invite' => true, 'project' => true, 'budget' => true, 'expense' => true], $done());

        // All done: the list disappears. A member never sees it.
        $this->get("/orgs/{$organization->id}/dashboard")->assertOk()->assertDontSee('Getting started');
    }

    public function test_only_managers_see_the_getting_started_list(): void
    {
        $organization = Organization::factory()->create();
        $this->addMember($organization, User::factory()->create(), Role::Owner);
        $member = $this->addMember($organization, User::factory()->create());

        $this->actingAs($member)->get("/orgs/{$organization->id}/dashboard")->assertOk()->assertDontSee('Getting started');
    }

    public function test_a_first_visit_sets_up_the_organization_and_goes_straight_to_its_first_project(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/orgs')->assertOk()->assertSee('Set up your organization')->assertDontSee('Your organizations');

        $response = $this->post('/orgs', ['name' => 'Abay Construction', 'kind' => 'construction', 'sample' => '0']);
        $organization = Organization::where('name', 'Abay Construction')->sole();
        $response->assertRedirect("/orgs/{$organization->id}/projects/create?template=builtin%3Abuilding");

        // The building template is already chosen on the form.
        $this->get("/orgs/{$organization->id}/projects/create?template=builtin:building")->assertOk()
            ->assertSee('value="builtin:building" selected', false);

        // Something else: an empty project. A sample project instead: the organization page.
        $this->post('/orgs', ['name' => 'Second', 'kind' => 'other'])->assertRedirect('/orgs/'.Organization::where('name', 'Second')->value('id').'/projects/create');
        $this->post('/orgs', ['name' => 'Third', 'kind' => 'ngo', 'sample' => '1'])->assertRedirect('/orgs/'.Organization::where('name', 'Third')->value('id'));
        $this->post('/orgs', ['name' => 'Fourth', 'kind' => 'mining'])->assertSessionHasErrors('kind');
    }

    public function test_someone_in_one_organization_goes_straight_to_it_and_sees_what_to_do_first(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $this->addMember($organization, $user, Role::Owner);

        $this->actingAs($user)->get('/')->assertRedirect("/orgs/{$organization->id}");
        $this->get("/orgs/{$organization->id}")->assertOk()->assertSee('Getting started')->assertSee('Create your first project');

        // With two, and no default chosen, they choose.
        $this->addMember(Organization::factory()->create(), $user);
        $this->get('/')->assertRedirect('/orgs');
        $this->get('/orgs')->assertOk()->assertSee('Your organizations')->assertSee('Create another organization');
    }

    public function test_the_organization_chosen_in_the_switcher_becomes_the_default_opened_after_log_in(): void
    {
        $user = User::factory()->create();
        $first = Organization::factory()->create(['name' => 'Abay Construction']);
        $second = Organization::factory()->create(['name' => 'Ethiopian Skylight Hotel']);
        $other = Organization::factory()->create(['name' => 'Not Mine']);
        $this->addMember($first, $user, Role::Owner);
        $this->addMember($second, $user);

        // The switcher shows the organization in use and offers the others, never someone else's.
        $this->actingAs($user)->get("/orgs/{$first->id}")->assertOk()
            ->assertSeeInOrder(['Abay Construction', 'Change organization', 'Abay Construction', 'Ethiopian Skylight Hotel', 'Create an organization'])
            ->assertSee('action="'.route('organizations.switch', $second).'"', false)
            ->assertDontSee('Not Mine');

        // Choosing one makes it the default and opens its dashboard...
        $this->post("/orgs/{$second->id}/switch")->assertRedirect("/orgs/{$second->id}/dashboard");
        $this->assertSame($second->id, $user->fresh()->default_organization_id);

        // ...which is where every later log-in goes. Merely visiting another does not change it.
        $this->get("/orgs/{$first->id}")->assertOk();
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/')->assertRedirect("/orgs/{$second->id}/dashboard");

        // Not an organization they cannot enter, nor one they have left.
        $this->post("/orgs/{$other->id}/switch")->assertNotFound();
        $second->users()->detach($user);
        $this->get('/')->assertRedirect('/orgs/'.$first->id);
    }

    public function test_a_new_organization_becomes_the_default(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/orgs', ['name' => 'Meron Builders', 'sample' => '1']);

        $this->assertSame(Organization::where('name', 'Meron Builders')->value('id'), $user->fresh()->default_organization_id);
    }

    public function test_someone_without_an_organization_is_asked_to_set_one_up_right_after_signing_in(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/')->assertRedirect('/orgs');
        $this->get('/orgs')->assertOk()->assertSee('Set up your organization')->assertSee('What kind of work are your projects?');
    }
}
