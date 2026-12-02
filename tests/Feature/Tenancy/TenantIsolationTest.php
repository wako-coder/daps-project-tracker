<?php

namespace Tests\Feature\Tenancy;

use App\Models\ApiToken;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\CustomField;
use App\Models\Expense;
use App\Models\Goal;
use App\Models\GuestInvitation;
use App\Models\IntakeForm;
use App\Models\Invitation;
use App\Models\Invoice;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectGuest;
use App\Models\ProjectTemplate;
use App\Models\ReportExport;
use App\Models\SavedFilter;
use App\Models\ScheduleBaseline;
use App\Models\SsoDomain;
use App\Models\Task;
use App\Models\TaskImport;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\Billing\Billing;
use App\Support\Projects\Documents;
use App\Support\Tasks\Dependencies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Proves that one organization's data never reaches a user of another.
 *
 * Two organizations are set up. "Entoto" is the victim; the intruder is a
 * signed-in admin of "Other", who tries to reach Entoto's data.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $entoto;

    private Project $entotoProject;

    private Task $entotoTask;

    private User $entotoAdmin;

    private Invitation $entotoInvitation;

    private Milestone $entotoMilestone;

    private Comment $entotoComment;

    private Attachment $entotoAttachment;

    private SavedFilter $entotoSavedFilter;

    private Label $entotoLabel;

    private Expense $entotoExpense;

    private ReportExport $entotoReportExport;

    private Invoice $entotoInvoice;

    /** @var array<string, int> */
    private array $entotoIds;

    private Organization $other;

    private User $intruder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entotoAdmin = User::factory()->create();
        $this->entoto = $this->organizationWith($this->entotoAdmin);
        $this->entotoProject = Project::factory()->for($this->entoto)->create(['name' => 'Secret Entoto Project']);
        $this->entotoTask = Task::factory()->for($this->entotoProject)->create(['title' => 'Secret Entoto Task']);
        $this->entotoInvitation = $this->entoto->invitations()->create([
            'email' => 'secret-entoto-invitee@example.com',
            'role' => 'member',
            'token_hash' => Invitation::hashToken('entoto-token'),
            'expires_at' => now()->addDays(7),
        ]);
        $this->entotoMilestone = Milestone::factory()->for($this->entotoProject)->create(['name' => 'Secret Entoto Milestone']);

        $this->entotoComment = Comment::factory()->for($this->entotoTask)->create(['body' => 'Secret Entoto Comment']);
        $this->entotoAttachment = $this->entotoTask->attachments()->create([
            'organization_id' => $this->entoto->id, 'project_id' => $this->entotoProject->id, 'disk' => 'local',
            'path' => 'org-0/secret.pdf', 'original_name' => 'Secret Entoto File.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1,
        ]);
        $this->entotoSavedFilter = $this->entoto->savedFilters()->forceCreate(['user_id' => $this->entotoAdmin->id, 'name' => 'Secret Entoto Filter', 'query' => ['project_id' => $this->entotoProject->id, 'status' => 'todo'], 'is_shared' => true]);

        $this->entotoLabel = Label::factory()->for($this->entoto)->create(['name' => 'Secret Entoto Label']);
        $this->entotoExpense = Expense::factory()->for($this->entotoProject)->create(['vendor' => 'Secret Entoto Vendor']);

        $this->entotoReportExport = $this->entoto->reportExports()->create(['user_id' => $this->entotoAdmin->id, 'type' => 'ledger', 'format' => 'csv', 'params' => ['from' => '2026-01-01', 'to' => '2026-01-31'], 'status' => 'done', 'disk' => 'local', 'path' => 'org-0/exports/secret.csv', 'expires_at' => now()->addDay()]);

        config(['plans.plans.team.price_santim' => 100_00]);
        $this->entotoInvoice = Billing::confirm(Billing::request($this->entoto, 'team', 1, $this->entotoAdmin))->invoice;

        // Integrations and task links of the victim organization, for the routes that take their ids.
        $prerequisite = Task::factory()->for($this->entotoProject)->create(['title' => 'Secret Entoto Prerequisite']);
        Dependencies::add($this->entotoTask, $prerequisite);
        $this->entotoIds = [
            'token' => ApiToken::forceCreate(['organization_id' => $this->entoto->id, 'name' => 'Secret Entoto Token', 'prefix' => 'pt_secret', 'token_hash' => str_repeat('a', 64), 'ability' => 'write'])->id,
            'endpoint' => WebhookEndpoint::forceCreate(['organization_id' => $this->entoto->id, 'url' => 'https://secret-entoto.example/hook', 'secret' => 'x', 'events' => ['task.created'], 'active' => true])->id,
            'prerequisite' => $prerequisite->id,
            'risk' => $this->entotoProject->risks()->forceCreate(['organization_id' => $this->entoto->id, 'kind' => 'risk', 'title' => 'Secret Entoto Risk', 'likelihood' => 3, 'impact' => 3])->id,
            'automation' => $this->entotoProject->automations()->forceCreate(['organization_id' => $this->entoto->id, 'trigger' => 'task_created', 'action' => 'priority', 'action_value' => 'high'])->id,
            'field' => CustomField::forceCreate(['organization_id' => $this->entoto->id, 'project_id' => $this->entotoProject->id, 'name' => 'Secret Entoto Field', 'type' => 'text'])->id,
            'template' => ProjectTemplate::forceCreate(['organization_id' => $this->entoto->id, 'name' => 'Secret Entoto Template', 'payload' => ['tasks' => []]])->id,
            'import' => TaskImport::forceCreate(['organization_id' => $this->entoto->id, 'project_id' => $this->entotoProject->id, 'original_name' => 'secret.csv', 'path' => 'org-0/imports/secret.csv', 'mapping' => ['title']])->id,
            'baseline' => ScheduleBaseline::forceCreate(['organization_id' => $this->entoto->id, 'project_id' => $this->entotoProject->id, 'name' => 'Secret Entoto Baseline', 'dates' => []])->id,
            'guest' => ProjectGuest::forceCreate(['organization_id' => $this->entoto->id, 'project_id' => $this->entotoProject->id, 'user_id' => User::factory()->create(['name' => 'Secret Entoto Guest'])->id])->id,
            'guestInvitation' => GuestInvitation::forceCreate(['organization_id' => $this->entoto->id, 'project_id' => $this->entotoProject->id, 'email' => 'secret-entoto-guest@example.et', 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addDay()])->id,
            'form' => IntakeForm::forceCreate(['organization_id' => $this->entoto->id, 'project_id' => $this->entotoProject->id, 'title' => 'Secret Entoto Form', 'token' => str_repeat('c', 32)])->id,
            'document' => Documents::create($this->entotoProject, 'Secret Entoto Document', 'Secret Entoto text', null, $this->entotoAdmin)->id,
            'goal' => Goal::forceCreate(['organization_id' => $this->entoto->id, 'title' => 'Secret Entoto Goal', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31'])->id,
            'domain' => SsoDomain::forceCreate(['organization_id' => $this->entoto->id, 'domain' => 'secret-entoto.example', 'verification_token' => str_repeat('d', 32)])->id,
            'entry' => $this->entotoProject->timeEntries()->forceCreate(['organization_id' => $this->entoto->id, 'user_id' => $this->entotoAdmin->id, 'spent_on' => '2026-12-01', 'minutes' => 60])->id,
        ];

        $this->intruder = User::factory()->create();
        $this->other = $this->organizationWith($this->intruder);
    }

    /** Every route registered under /orgs/{organization}. */
    private function organizationRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'orgs/{organization}'))
            ->values()
            ->all();
    }

    /** The URL of a route, filled in with Entoto's real ids. */
    private function entotoUrl(RoutingRoute $route): string
    {
        $ids = [
            'organization' => $this->entoto->id,
            'project' => $this->entotoProject->id,
            'task' => $this->entotoTask->id,
            'user' => $this->entotoAdmin->id,
            'invitation' => $this->entotoInvitation->id,
            'milestone' => $this->entotoMilestone->id,
            'comment' => $this->entotoComment->id,
            'attachment' => $this->entotoAttachment->id,
            'savedFilter' => $this->entotoSavedFilter->id,
            'label' => $this->entotoLabel->id,
            'budgetCategory' => $this->entoto->budgetCategories()->first()->id,
            'expense' => $this->entotoExpense->id,
            'invoice' => $this->entotoInvoice->id,
            'tokenId' => $this->entotoIds['token'],
            'endpointId' => $this->entotoIds['endpoint'],
            'prerequisiteId' => $this->entotoIds['prerequisite'],
            'risk' => $this->entotoIds['risk'],
            'entryId' => $this->entotoIds['entry'],
            'automation' => $this->entotoIds['automation'],
            'fieldId' => $this->entotoIds['field'],
            'templateId' => $this->entotoIds['template'],
            'importId' => $this->entotoIds['import'],
            'baselineId' => $this->entotoIds['baseline'],
            'guestId' => $this->entotoIds['guest'],
            'formId' => $this->entotoIds['form'],
            'goalId' => $this->entotoIds['goal'],
            'domainId' => $this->entotoIds['domain'],
            'documentId' => $this->entotoIds['document'],
            'version' => 1,
            'invitationId' => $this->entotoIds['guestInvitation'],
            'reportExport' => $this->entotoReportExport->id,
            'type' => 'portfolio',
        ];

        return route($route->getName(), array_intersect_key($ids, array_flip($route->parameterNames())));
    }

    public function test_the_organization_list_shows_only_organizations_the_user_belongs_to(): void
    {
        $this->actingAs($this->intruder)
            ->get('/orgs')
            ->assertOk()
            ->assertSee($this->other->name)
            ->assertDontSee($this->entoto->name);
    }

    /**
     * The headline test. It walks every route under /orgs/{organization} with
     * every HTTP method it accepts, using Entoto's real ids, as the intruder.
     * New routes are covered automatically.
     */
    public function test_a_user_gets_404_on_every_route_of_an_organization_they_do_not_belong_to(): void
    {
        $routes = $this->organizationRoutes();
        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                // There are more routes than the per-minute write limit; this test is about access, not that limit.
                Cache::flush();
                $response = $this->actingAs($this->intruder)->call($method, $this->entotoUrl($route));

                $this->assertSame(404, $response->getStatusCode(), "{$method} {$route->uri()} must be 404 for a non-member");
                $response->assertDontSee('Secret Entoto');
            }
        }

        // The write attempts above changed nothing.
        $this->assertModelExists($this->entotoProject);
        $this->assertModelExists($this->entotoTask);
        $this->assertSame(1, $this->entoto->users()->count());
        $this->assertSame(1, $this->entoto->projects()->count());
        // The task and its prerequisite.
        $this->assertSame(2, $this->entotoProject->tasks()->count());
        $this->assertModelExists($this->entotoInvitation);
        $this->assertModelExists($this->entotoComment);
        $this->assertModelExists($this->entotoAttachment);
        $this->assertSame(1, DB::table('task_dependencies')->count());
        $this->assertNull(ApiToken::find($this->entotoIds['token'])->revoked_at);
        $this->assertModelExists(WebhookEndpoint::find($this->entotoIds['endpoint']));
    }

    /** A guard against the easiest mistake: adding a route and forgetting the middleware. */
    public function test_every_organization_route_is_behind_auth_and_the_membership_middleware(): void
    {
        foreach ($this->organizationRoutes() as $route) {
            $middleware = $route->gatherMiddleware();

            $this->assertContains('auth', $middleware, "{$route->uri()} is missing auth");
            $this->assertContains('member', $middleware, "{$route->uri()} is missing the membership middleware");
            $this->assertTrue($route->enforcesScopedBindings(), "{$route->uri()} does not scope its bindings");
        }
    }

    /** Being a member of your own organization must not unlock ids from another one. */
    public function test_another_organizations_project_and_task_ids_do_not_resolve_under_my_organization(): void
    {
        $myProject = Project::factory()->for($this->other)->create();

        $this->actingAs($this->intruder);

        // Entoto's project under my organization's URL.
        $this->get("/orgs/{$this->other->id}/projects/{$this->entotoProject->id}")->assertNotFound();
        $this->put("/orgs/{$this->other->id}/projects/{$this->entotoProject->id}", ['name' => 'Hijacked', 'budget' => '1'])->assertNotFound();
        $this->delete("/orgs/{$this->other->id}/projects/{$this->entotoProject->id}")->assertNotFound();

        // Entoto's task under my own project's URL.
        $this->get("/orgs/{$this->other->id}/projects/{$myProject->id}/tasks/{$this->entotoTask->id}/edit")->assertNotFound();
        $this->put("/orgs/{$this->other->id}/projects/{$myProject->id}/tasks/{$this->entotoTask->id}", ['title' => 'Hijacked', 'estimated_cost' => '1', 'status' => 'done', 'priority' => 'high'])->assertNotFound();
        $this->delete("/orgs/{$this->other->id}/projects/{$myProject->id}/tasks/{$this->entotoTask->id}")->assertNotFound();

        // Entoto's admin is not a member of my organization, so I cannot change or remove them here.
        $this->put("/orgs/{$this->other->id}/members/{$this->entotoAdmin->id}", ['role' => 'member'])->assertNotFound();
        $this->delete("/orgs/{$this->other->id}/members/{$this->entotoAdmin->id}")->assertNotFound();

        $this->assertSame('Secret Entoto Project', $this->entotoProject->fresh()->name);
        $this->assertSame('Secret Entoto Task', $this->entotoTask->fresh()->title);
    }

    /** Ids smuggled into the request body are ignored: the tenant comes from the URL only. */
    public function test_a_task_cannot_be_planted_in_another_organizations_project_through_the_request_body(): void
    {
        $myProject = Project::factory()->for($this->other)->create();

        $this->actingAs($this->intruder)
            ->post("/orgs/{$this->other->id}/projects/{$myProject->id}/tasks", [
                'title' => 'Planted',
                'estimated_cost' => '10',
                'status' => 'todo',
                'priority' => 'medium',
                'project_id' => $this->entotoProject->id,
            ])
            ->assertRedirect();

        $this->assertSame($myProject->id, Task::where('title', 'Planted')->sole()->project_id);
        // The task and its prerequisite.
        $this->assertSame(2, $this->entotoProject->tasks()->count());
    }

    public function test_a_removed_member_loses_access_immediately(): void
    {
        $member = $this->addMember($this->entoto, User::factory()->create());

        $this->actingAs($member)->get("/orgs/{$this->entoto->id}")->assertOk();

        $this->entoto->users()->detach($member);

        $this->actingAs($member)->get("/orgs/{$this->entoto->id}")->assertNotFound();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/orgs')->assertRedirect('/login');
        $this->get("/orgs/{$this->entoto->id}")->assertRedirect('/login');
        $this->get("/orgs/{$this->entoto->id}/projects/{$this->entotoProject->id}")->assertRedirect('/login');
    }
}
