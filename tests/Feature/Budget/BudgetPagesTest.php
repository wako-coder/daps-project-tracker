<?php

namespace Tests\Feature\Budget;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\BudgetCategory;
use App\Models\BudgetLine;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Budget\Budget;
use App\Support\Budget\BudgetFigures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The project budget page, revising a budget and the revision history. */
class BudgetPagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private Project $project;

    private Organization $other;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Admin']), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Tower', 'budget_santim' => 1_000_000_00]);

        $this->outsider = User::factory()->create();
        $this->other = $this->organizationWith($this->outsider);
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/budget{$path}";
    }

    private function category(string $name): BudgetCategory
    {
        return $this->organization->budgetCategories()->where('name', $name)->sole();
    }

    private function expense(string $category, int $santim, ExpenseStatus $status): Expense
    {
        return Expense::factory()->for($this->project)->status($status)->create([
            'amount_santim' => $santim,
            'budget_category_id' => $this->category($category)->id,
        ]);
    }

    /** @return array<int, int> */
    private function lines(): array
    {
        return $this->project->budgetLines()->orderBy('budget_category_id')->pluck('amount_santim', 'budget_category_id')->all();
    }

    private function assertNothingRevised(): void
    {
        $this->assertSame(1, $this->project->revisions()->count());
        $this->assertSame([1_000_000_00, 1], [$this->project->fresh()->budget_santim, $this->project->fresh()->budget_version]);
        $this->assertSame([$this->category('Other')->id => 1_000_000_00], $this->lines());
    }

    // ---- The budget page

    public function test_the_budget_page_shows_the_figures_and_every_category_with_exact_amounts(): void
    {
        $this->travelTo('2026-03-01 10:00:00');
        $this->actingAs($this->admin);
        Budget::revise($this->project, [$this->category('Labour')->id => 600_000_00, $this->category('Materials')->id => 400_000_00], 'Split by category', $this->admin);
        $this->travelBack();

        $this->expense('Labour', 150_000_50, ExpenseStatus::Approved);
        $this->expense('Labour', 50_000_00, ExpenseStatus::Paid);
        $this->expense('Labour', 20_000_00, ExpenseStatus::Submitted);
        $this->expense('Labour', 99_999_99, ExpenseStatus::Rejected);
        $this->expense('Materials', 10_000_25, ExpenseStatus::Submitted);
        $this->expense('Materials', 1_234_56, ExpenseStatus::Draft);
        // Spending under a category that has no budget line.
        $this->expense('Transport', 5_000_00, ExpenseStatus::Approved);

        Task::factory()->for($this->project)->create(['estimated_cost_santim' => 30_000_00, 'status' => TaskStatus::Todo]);
        Task::factory()->for($this->project)->create(['estimated_cost_santim' => 40_000_00, 'status' => TaskStatus::Done]);

        $response = $this->actingAs($this->viewer)->get($this->url())->assertOk();

        // The header figures.
        $response->assertSeeInOrder([
            'Budget', 'ETB 1,000,000.00',
            'Spent', 'ETB 205,000.50',
            'Waiting for approval', 'ETB 30,000.25',
            'Remaining', 'ETB 794,999.50',
            'Planned', 'ETB 70,000.00',
            'Forecast', 'ETB 235,000.50',
            '20% of budget spent',
        ]);
        $response->assertDontSee('Over budget');
        $response->assertSee('Revision 2, changed on 1 Mar 2026 13:00 by Almaz Admin.');
        $response->assertSee($this->url('/history'));

        // The rows, in category order, then the totals.
        $response->assertSeeInOrder([
            'By category',
            'Labour', 'ETB 600,000.00', 'ETB 200,000.50', 'ETB 20,000.00', 'ETB 399,999.50', '33% spent',
            'Materials', 'ETB 400,000.00', 'ETB 0.00', 'ETB 10,000.25', 'ETB 400,000.00', '0% spent',
            'Transport', 'ETB 0.00', 'ETB 5,000.00', 'ETB 0.00', '-ETB 5,000.00', 'No budget', 'Overspent',
            'Total', 'ETB 1,000,000.00', 'ETB 205,000.50', 'ETB 30,000.25', 'ETB 794,999.50',
        ]);
        $response->assertSee('<td class="num danger">-ETB 5,000.00</td>', false);
        $response->assertDontSee('99,999.99')->assertDontSee('1,234.56');

        $this->assertSame([
            ['Labour', 600_000_00, 200_000_50, 20_000_00, 399_999_50, 33, false],
            ['Materials', 400_000_00, 0, 10_000_25, 400_000_00, 0, false],
            ['Transport', 0, 5_000_00, 0, -5_000_00, 100, true],
        ], array_map(fn (array $row) => [$row['category'], $row['budget'], $row['actual'], $row['pending'], $row['remaining'], $row['percent'], $row['over']], $response->viewData('rows')));

        // The totals row equals the project figures exactly.
        $figures = BudgetFigures::forProject($this->project->fresh());
        $this->assertSame(
            ['budget' => $figures->budget, 'actual' => $figures->actual, 'pending' => $figures->pending, 'remaining' => $figures->remaining()],
            $response->viewData('totals'),
        );
        $this->assertSame(['budget' => 1_000_000_00, 'actual' => 205_000_50, 'pending' => 30_000_25, 'remaining' => 794_999_50], $response->viewData('totals'));

        // A viewer is not offered the revise form.
        $response->assertDontSee('Revise budget');
        $this->actingAs($this->admin)->get($this->url())->assertOk()->assertSee('Revise budget');
    }

    public function test_an_overspent_project_is_marked_and_its_bar_is_capped(): void
    {
        $project = Project::factory()->for($this->organization)->create(['budget_santim' => 100_00]);
        Expense::factory()->for($project)->approved()->create(['amount_santim' => 250_00]);

        $response = $this->actingAs($this->member)->get("/orgs/{$this->organization->id}/projects/{$project->id}/budget")->assertOk();

        $response->assertSee('Over budget')->assertSee('Over budget by ETB 150.00')->assertSee('250% of budget spent');
        $response->assertSee('-ETB 150.00')->assertSee('Overspent')->assertSee('Baseline budget, set on');
        $response->assertSee('width: 100%', false)->assertDontSee('width: 250%', false);
    }

    public function test_a_project_without_budget_or_expenses_has_an_empty_table(): void
    {
        $project = Project::factory()->for($this->organization)->create(['budget_santim' => 0]);

        $this->actingAs($this->viewer)->get("/orgs/{$this->organization->id}/projects/{$project->id}/budget")
            ->assertOk()->assertSee('No budget and no expenses yet.');
    }

    // ---- Revising

    public function test_the_revise_form_offers_active_categories_and_archived_ones_that_have_a_line(): void
    {
        $labour = $this->category('Labour');
        $transport = $this->category('Transport');
        $equipment = $this->category('Equipment');
        Budget::revise($this->project, [$labour->id => 250_000_50, $transport->id => 10_000_00]);
        $transport->update(['archived_at' => now()]);
        $equipment->update(['archived_at' => now()]);

        $response = $this->actingAs($this->admin)->get($this->url('/edit'))->assertOk();

        $response->assertSee('name="amounts['.$labour->id.']"', false)->assertSee('value="250000.50"', false);
        $response->assertSee('name="amounts['.$this->category('Materials')->id.']"', false);
        // Archived with a line: still there, marked. Archived without one: not offered.
        $response->assertSee('name="amounts['.$transport->id.']"', false)->assertSee('value="10000.00"', false)->assertSee('(archived)');
        $response->assertDontSee('name="amounts['.$equipment->id.']"', false);
        $response->assertSee('Reason for the change');

        // And it is refused when sent anyway.
        $this->post($this->url(), ['amounts' => [$equipment->id => '500'], 'reason' => 'Sneak it in'])
            ->assertSessionHasErrors(['amounts' => 'An archived category cannot be given a budget. Restore it first.']);
        $this->assertSame(2, $this->project->revisions()->count());
    }

    public function test_a_manager_can_revise_the_budget_by_category(): void
    {
        $labour = $this->category('Labour');
        $materials = $this->category('Materials');
        $other = $this->category('Other');

        foreach ([$this->admin, $this->owner] as $index => $manager) {
            $this->actingAs($manager)
                ->post($this->url(), [
                    'amounts' => [$labour->id => '400000', $materials->id => $index === 0 ? '350000.5' : '350000.75', $other->id => ''],
                    'reason' => 'Client approved a smaller scope',
                ])
                ->assertSessionHasNoErrors()
                ->assertRedirect($this->url())
                ->assertSessionHas('status', 'Budget revised. This is revision '.($index + 2).'.');
        }

        $this->project->refresh();
        $this->assertSame([750_000_75, 3], [$this->project->budget_santim, $this->project->budget_version]);
        $this->assertSame([$labour->id => 400_000_00, $materials->id => 350_000_75], $this->lines());

        $second = $this->project->revisions()->where('version', 2)->sole();
        $this->assertSame([750_000_50, 'Client approved a smaller scope', $this->admin->id], [$second->total_santim, $second->reason, $second->created_by]);
        $this->assertEquals([
            ['category_id' => $labour->id, 'category' => 'Labour', 'amount_santim' => 400_000_00],
            ['category_id' => $materials->id, 'category' => 'Materials', 'amount_santim' => 350_000_50],
        ], $second->lines);
        $this->assertSame($this->owner->id, $this->project->revisions()->where('version', 3)->sole()->created_by);

        // The baseline is untouched, and the change is in the audit log.
        $this->assertSame(1_000_000_00, $this->project->revisions()->where('version', 1)->sole()->total_santim);
        $this->assertSame(2, AuditEvent::where('action', 'budget.revised')->count());
    }

    public function test_a_category_the_form_leaves_out_keeps_its_amount(): void
    {
        $labour = $this->category('Labour');

        $this->actingAs($this->admin)
            ->post($this->url(), ['amounts' => [$labour->id => '100'], 'reason' => 'Add labour'])
            ->assertSessionHasNoErrors();

        $this->assertSame([$labour->id => 100_00, $this->category('Other')->id => 1_000_000_00], $this->lines());
        $this->assertSame(1_000_100_00, $this->project->fresh()->budget_santim);
    }

    public function test_a_revision_needs_a_reason_and_well_formed_amounts(): void
    {
        $labour = $this->category('Labour');
        $field = "amounts.{$labour->id}";

        $this->actingAs($this->admin);

        $this->post($this->url(), ['amounts' => [$labour->id => '100']])->assertSessionHasErrors('reason');
        $this->post($this->url(), ['amounts' => [$labour->id => '100'], 'reason' => '   '])->assertSessionHasErrors('reason');
        $this->post($this->url(), ['amounts' => [$labour->id => '100'], 'reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
        $this->post($this->url(), ['reason' => 'No amounts'])->assertSessionHasErrors('amounts');
        $this->post($this->url(), ['amounts' => '100', 'reason' => 'Not a list'])->assertSessionHasErrors('amounts');

        foreach (['abc', '1,000', '1.234', '1e3', '-5', '-0.01', ' 5 0'] as $bad) {
            $this->post($this->url(), ['amounts' => [$labour->id => $bad], 'reason' => 'Bad amount'])
                ->assertSessionHasErrors([$field => 'Enter each amount in Birr, for example 250000 or 250000.50. An amount cannot be negative.']);
        }

        $this->post($this->url(), ['amounts' => [$labour->id => ['1']], 'reason' => 'Bad amount'])->assertSessionHasErrors($field);

        $this->assertNothingRevised();

        // The refusal is shown on the form, with what was typed.
        $this->from($this->url('/edit'))->followingRedirects()
            ->post($this->url(), ['amounts' => [$labour->id => '-5', $this->category('Other')->id => ''], 'reason' => 'Keep me'])
            ->assertOk()->assertSee('An amount cannot be negative.')->assertSee('value="-5"', false)->assertSee('Keep me');
    }

    public function test_a_category_of_another_organization_is_refused_and_nothing_is_saved(): void
    {
        $foreign = $this->other->budgetCategories()->where('name', 'Labour')->sole();

        $this->actingAs($this->admin);

        $this->post($this->url(), ['amounts' => [$this->category('Labour')->id => '100', $foreign->id => '500'], 'reason' => 'Smuggle'])
            ->assertSessionHasErrors(['amounts' => 'Choose budget categories from this organization.']);
        $this->post($this->url(), ['amounts' => ['abc' => '500'], 'reason' => 'Junk'])->assertSessionHasErrors('amounts');
        $this->post($this->url(), ['amounts' => ['99999999999999999999' => '500'], 'reason' => 'Junk'])->assertSessionHasErrors('amounts');
        $this->post($this->url(), ['amounts' => ['-1' => '500'], 'reason' => 'Junk'])->assertSessionHasErrors('amounts');

        $this->assertNothingRevised();
        $this->assertSame(0, BudgetLine::where('budget_category_id', $foreign->id)->count());

        // Ownership fields in the body are ignored: the project comes from the URL.
        $foreignProject = Project::factory()->for($this->other)->create(['budget_santim' => 7_00]);
        $this->post($this->url(), ['amounts' => [$this->category('Labour')->id => '100'], 'reason' => 'Plant', 'project_id' => $foreignProject->id, 'organization_id' => $this->other->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(7_00, $foreignProject->fresh()->budget_santim);
        $this->assertSame(1, $foreignProject->revisions()->count());
    }

    public function test_a_member_and_a_viewer_cannot_revise(): void
    {
        foreach ([$this->member, $this->viewer] as $user) {
            $this->actingAs($user);

            $this->get($this->url('/edit'))->assertForbidden();
            $this->post($this->url(), ['amounts' => [$this->category('Labour')->id => '100'], 'reason' => 'Not allowed'])->assertForbidden();
        }

        $this->assertNothingRevised();
    }

    public function test_an_unchanged_form_creates_no_revision(): void
    {
        $this->actingAs($this->admin);

        $amounts = [$this->category('Labour')->id => '', $this->category('Materials')->id => '0', $this->category('Other')->id => '1000000.0'];

        $this->post($this->url(), ['amounts' => $amounts, 'reason' => 'Just looking'])
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->url())
            ->assertSessionHas('status', 'Nothing changed, so the budget was not revised.');

        $this->assertNothingRevised();
        $this->assertSame(0, AuditEvent::where('action', 'budget.revised')->count());

        $this->followingRedirects()->post($this->url(), ['amounts' => $amounts, 'reason' => 'Just looking'])->assertOk()->assertSee('Nothing changed');
    }

    // ---- History

    public function test_the_history_lists_revisions_newest_first_with_what_changed(): void
    {
        $labour = $this->category('Labour');
        $materials = $this->category('Materials');

        $this->travelTo('2026-03-01 10:00:00');
        Budget::revise($this->project, [$labour->id => 400_000_00, $materials->id => 350_000_00], 'Smaller scope', $this->admin);
        $this->travelTo('2026-04-02 21:30:00');
        Budget::revise($this->project, [$labour->id => 450_000_00, $materials->id => 300_000_00, $this->category('Transport')->id => 25_000_50], 'More labour', $this->owner);
        $this->travelBack();

        $response = $this->actingAs($this->viewer)->get($this->url('/history'))->assertOk();

        // Baseline against the current revision, per category.
        $response->assertSeeInOrder([
            'Baseline vs current',
            'Labour', 'ETB 0.00', 'ETB 450,000.00', 'Increased by ETB 450,000.00',
            'Materials', 'ETB 0.00', 'ETB 300,000.00', 'Increased by ETB 300,000.00',
            'Transport', 'ETB 0.00', 'ETB 25,000.50', 'Increased by ETB 25,000.50',
            'Other', 'ETB 1,000,000.00', 'ETB 0.00', 'Decreased by ETB 1,000,000.00',
            'Total', 'ETB 1,000,000.00', 'ETB 775,000.50', 'Decreased by ETB 224,999.50',
        ]);

        // Newest first, in the reader's time zone (Addis Ababa is UTC+3), each with its changes.
        $response->assertSeeInOrder([
            'Revisions',
            'Revision 3', 'Current', '3 Apr 2026 00:30', $this->owner->name, 'More labour', 'ETB 775,000.50', 'Increased by ETB 25,000.50',
            'Labour', 'ETB 400,000.00 → ETB 450,000.00', 'Increased by ETB 50,000.00',
            'Materials', 'ETB 350,000.00 → ETB 300,000.00', 'Decreased by ETB 50,000.00',
            'Transport', 'ETB 0.00 → ETB 25,000.50', 'Increased by ETB 25,000.50',
            'Revision 2', '1 Mar 2026 13:00', 'Almaz Admin', 'Smaller scope', 'ETB 750,000.00', 'Decreased by ETB 250,000.00',
            'Labour', 'ETB 0.00 → ETB 400,000.00', 'Increased by ETB 400,000.00',
            'Materials', 'ETB 0.00 → ETB 350,000.00',
            'Other', 'ETB 1,000,000.00 → ETB 0.00', 'Decreased by ETB 1,000,000.00',
            'Baseline', 'Initial budget', 'ETB 1,000,000.00', 'Other', 'ETB 1,000,000.00',
        ]);
        $response->assertDontSee('Revision 1');

        $this->assertSame([3, 2, 1], $response->viewData('revisions')->pluck('version')->all());
    }

    public function test_a_revision_reports_its_differences_from_an_earlier_one(): void
    {
        $labour = $this->category('Labour');
        $other = $this->category('Other');

        $baseline = $this->project->revisions()->sole();
        $second = Budget::revise($this->project, [$labour->id => 300_00, $other->id => 1_000_000_00]);
        // A later rename does not rewrite history.
        $labour->update(['name' => 'Wages']);

        $this->assertSame([$other->id => 1_000_000_00], $baseline->amounts());
        $this->assertTrue($baseline->isBaseline());
        $this->assertFalse($second->isBaseline());

        $this->assertSame(
            [['category_id' => $labour->id, 'category' => 'Labour', 'old' => 0, 'new' => 300_00, 'difference' => 300_00]],
            $second->differencesFrom($baseline),
        );
        $this->assertSame(
            [
                ['category_id' => $labour->id, 'category' => 'Labour', 'old' => 0, 'new' => 300_00, 'difference' => 300_00],
                ['category_id' => $other->id, 'category' => 'Other', 'old' => 1_000_000_00, 'new' => 1_000_000_00, 'difference' => 0],
            ],
            $second->differencesFrom($baseline, onlyChanged: false),
        );
        $this->assertSame(
            [['category_id' => $other->id, 'category' => 'Other', 'old' => 0, 'new' => 1_000_000_00, 'difference' => 1_000_000_00]],
            $baseline->differencesFrom(null),
        );
    }

    public function test_a_project_never_revised_shows_only_its_baseline(): void
    {
        $this->actingAs($this->member)->get($this->url('/history'))
            ->assertOk()
            ->assertSee('The budget has not been revised since the baseline.')
            ->assertSee('Baseline')
            ->assertSee('Initial budget');
    }

    public function test_the_history_is_paginated_and_compares_across_pages(): void
    {
        $labour = $this->category('Labour');

        foreach (range(1, 25) as $step) {
            Budget::revise($this->project, [$labour->id => $step * 100], "Step {$step}", $this->admin);
        }

        $first = $this->actingAs($this->admin)->get($this->url('/history'))->assertOk();
        $this->assertSame(range(26, 2), $first->viewData('revisions')->pluck('version')->all());
        // Revision 2 is compared with the baseline, which is on the next page.
        $first->assertSeeInOrder(['Revision 2', 'Step 1', 'Labour', 'ETB 0.00 → ETB 1.00', 'Other', 'ETB 1,000,000.00 → ETB 0.00']);
        $first->assertSee('Page 1 of 2')->assertDontSee('Initial budget');

        $this->get($this->url('/history?page=2'))->assertOk()->assertSee('Initial budget')->assertDontSee('Step 1');
    }

    // ---- Isolation

    public function test_an_outsider_and_a_foreign_project_id_get_404(): void
    {
        $this->actingAs($this->outsider);

        $this->get($this->url())->assertNotFound();
        $this->get($this->url('/edit'))->assertNotFound();
        $this->get($this->url('/history'))->assertNotFound();
        $this->post($this->url(), ['amounts' => [$this->category('Labour')->id => '100'], 'reason' => 'Intrusion'])->assertNotFound();

        // This organization's project under the outsider's own organization.
        $mine = "/orgs/{$this->other->id}/projects/{$this->project->id}/budget";
        $this->get($mine)->assertNotFound();
        $this->get("{$mine}/edit")->assertNotFound();
        $this->get("{$mine}/history")->assertNotFound();
        $this->post($mine, ['amounts' => [$this->other->budgetCategories()->first()->id => '100'], 'reason' => 'Intrusion'])->assertNotFound();

        $this->assertNothingRevised();
    }
}
