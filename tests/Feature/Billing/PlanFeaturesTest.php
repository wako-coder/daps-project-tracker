<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\IntakeForm;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Integrations\CalendarFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Which parts of the product each plan opens. */
class PlanFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->project = Project::factory()->for($this->organization)->create();
    }

    /** @return array<string, string> page => feature */
    private function pages(): array
    {
        $org = "/orgs/{$this->organization->id}";
        $project = "{$org}/projects/{$this->project->id}";

        return [
            "{$org}/templates" => 'templates',
            "{$org}/workload" => 'workload',
            "{$project}/docs" => 'documents',
            "{$project}/forms" => 'intake_forms',
            "{$project}/guests" => 'guests',
            "{$org}/goals" => 'goals',
            "{$org}/portfolio" => 'goals',
        ];
    }

    public function test_each_plan_opens_its_own_features(): void
    {
        $open = [
            'free' => [],
            'team' => ['templates', 'workload', 'documents', 'intake_forms', 'guests'],
            'business' => ['templates', 'workload', 'documents', 'intake_forms', 'guests', 'goals'],
        ];

        foreach ($open as $plan => $features) {
            $this->onPlan($this->organization, $plan);

            foreach ($this->pages() as $page => $feature) {
                $response = $this->actingAs($this->owner)->get($page);

                if (in_array($feature, $features, true)) {
                    $response->assertOk();
                } else {
                    $response->assertForbidden()->assertSee('See plans');
                }
            }
        }
    }

    public function test_free_hides_paid_links_and_keeps_custom_fields_and_import(): void
    {
        $this->onPlan($this->organization, 'free');
        $this->actingAs($this->owner);

        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}")->assertOk()->assertDontSee('>Documents<', false);
        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/settings")->assertOk()
            ->assertDontSee('Save as template')->assertDontSee('<strong>Forms</strong>', false)
            ->assertSee('Task fields')->assertSee('Import tasks');
        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/fields")->assertOk();
        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/import")->assertOk();
        $this->get("/orgs/{$this->organization->id}/projects/create")->assertOk()->assertDontSee('Start from a template');

        // A change is sent back with the reason.
        $this->post("/orgs/{$this->organization->id}/goals", ['title' => 'X'])->assertSessionHasErrors('plan');
    }

    public function test_public_forms_and_calendar_feeds_stop_when_the_plan_no_longer_has_them(): void
    {
        $this->onPlan($this->organization, 'team');
        $form = IntakeForm::forceCreate(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'title' => 'Report', 'token' => str_repeat('a', 32)]);
        Task::factory()->for($this->project)->create(['title' => 'Due soon', 'assignee_id' => $this->owner->id, 'due_date' => now()->addDays(2)]);
        $feed = CalendarFeed::reset($this->owner);

        $this->get("/f/{$form->token}")->assertOk();
        $this->assertStringContainsString('Due soon', $this->get($feed)->assertOk()->getContent());

        $this->onPlan($this->organization, 'free');
        $this->get("/f/{$form->token}")->assertNotFound();
        $this->assertStringNotContainsString('Due soon', $this->get($feed)->assertOk()->getContent());
    }

    public function test_prices_are_set(): void
    {
        $this->assertSame(1_500_00, config('plans.plans.team.price_santim'));
        $this->assertSame(4_500_00, config('plans.plans.business.price_santim'));

        $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}/settings/billing")->assertOk()
            ->assertSee('ETB 1,500.00')->assertSee('ETB 4,500.00')->assertSee('Goals and portfolio');
    }
}
