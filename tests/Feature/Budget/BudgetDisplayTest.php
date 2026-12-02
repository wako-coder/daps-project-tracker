<?php

namespace Tests\Feature\Budget;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\ExpenseStatus;
use App\Enums\TaskStatus;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** How a project's money is shown: the figures on the project page and the bar on lists. */
class BudgetDisplayTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->organization = $this->organizationWith($this->admin);
    }

    private function project(int $budget): Project
    {
        return Project::factory()->for($this->organization)->create(['budget_santim' => $budget]);
    }

    private function expense(Project $project, int $santim, ExpenseStatus $status): Expense
    {
        return Expense::factory()->for($project)->status($status)->create(['amount_santim' => $santim]);
    }

    private function page(Project $project): string
    {
        return $this->actingAs($this->admin)
            ->get("/orgs/{$this->organization->id}/projects/{$project->id}")
            ->assertOk()
            ->getContent();
    }

    /** @return array{class: string, text: string} one figure of the "Spent vs budget" card */
    private function figure(string $html, string $name): array
    {
        $this->assertSame(1, preg_match('/<dd data-figure="'.$name.'"(?: class="([^"]*)")?>([^<]*)<\/dd>/', $html, $match), "Figure {$name} is on the page once.");

        return ['class' => trim($match[1]), 'text' => trim($match[2])];
    }

    /** The bar as a list page shows it, for a project loaded the way lists load it. */
    private function bar(Project $project): string
    {
        return (string) $this->view('partials.budget-bar', [
            'project' => $this->organization->projects()->withCostTotals()->findOrFail($project->id),
        ]);
    }

    private function assertSegments(string $html, int $spent, ?int $pending): void
    {
        $this->assertStringContainsString('data-segment="spent" style="width: '.$spent.'%"', $html);

        if ($pending === null) {
            $this->assertStringNotContainsString('data-segment="pending"', $html);
        } else {
            $this->assertStringContainsString('data-segment="pending" style="width: '.$pending.'%"', $html);
        }
    }

    // ---- The project page

    public function test_the_project_page_shows_every_figure_to_the_santim(): void
    {
        $project = $this->project(1_000_000_00);

        $approved = $this->expense($project, 300_000_00, ExpenseStatus::Approved);
        $this->expense($project, 120_000_50, ExpenseStatus::Paid);
        $this->expense($project, 70_000_25, ExpenseStatus::Submitted);
        $this->expense($project, 9_999_99, ExpenseStatus::Rejected);
        $this->expense($project, 8_888_88, ExpenseStatus::Draft);
        ExpenseWorkflow::correct($approved, $this->admin, -20_000_00, 'Invoice was entered too high');

        Task::factory()->for($project)->create(['estimated_cost_santim' => 250_000_00, 'status' => TaskStatus::Done]);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 100_000_75, 'status' => TaskStatus::InProgress]);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 50_000_00, 'status' => TaskStatus::Todo]);

        // Another project's money must not leak in.
        $this->expense($this->project(5_000_00), 4_321_00, ExpenseStatus::Approved);

        $html = $this->page($project);

        // 300,000.00 + 120,000.50 - 20,000.00
        $this->assertSame(['class' => '', 'text' => 'ETB 400,000.50'], $this->figure($html, 'spent'));
        $this->assertSame(['class' => '', 'text' => 'ETB 70,000.25'], $this->figure($html, 'pending'));
        $this->assertSame(['class' => '', 'text' => 'ETB 599,999.50'], $this->figure($html, 'remaining'));
        $this->assertSame(['class' => '', 'text' => 'ETB 400,000.75'], $this->figure($html, 'planned'));
        // 400,000.50 spent + 150,000.75 of tasks not yet done
        $this->assertSame(['class' => '', 'text' => 'ETB 550,001.25'], $this->figure($html, 'forecast'));

        $this->assertStringContainsString('ETB 1,000,000.00', $html);
        $this->assertStringContainsString('40% used', $html);
        $this->assertStringContainsString('7% waiting for approval', $html);
        $this->assertSegments($html, 40, 7);

        foreach (['over budget', 'forecast above budget', 'planned work exceeds budget', 'ETB 9,999.99', 'ETB 8,888.88', 'ETB 4,321.00'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }

    public function test_the_project_page_marks_an_overspent_project(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 1_200_00, ExpenseStatus::Approved);
        $this->expense($project, 300_00, ExpenseStatus::Submitted);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 500_00]);

        $html = $this->page($project);

        $this->assertSame(['class' => 'danger', 'text' => '-ETB 200.00'], $this->figure($html, 'remaining'));
        $this->assertSame(['class' => 'danger', 'text' => 'ETB 1,700.00'], $this->figure($html, 'forecast'));
        $this->assertSame(['class' => '', 'text' => 'ETB 500.00'], $this->figure($html, 'planned'));
        $this->assertStringContainsString('120% used', $html);
        $this->assertStringContainsString('over budget', $html);
        $this->assertStringContainsString('forecast above budget', $html);
        // The bar is full of spent money: no room is left for the pending segment.
        $this->assertSegments($html, 100, null);
    }

    public function test_the_project_page_marks_a_forecast_above_the_budget_before_the_money_is_spent(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 600_00, ExpenseStatus::Approved);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 300_00, 'status' => TaskStatus::Done]);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 500_00]);

        $html = $this->page($project);

        $this->assertSame(['class' => '', 'text' => 'ETB 400.00'], $this->figure($html, 'remaining'));
        $this->assertSame(['class' => 'danger', 'text' => 'ETB 1,100.00'], $this->figure($html, 'forecast'));
        $this->assertSame(['class' => '', 'text' => 'ETB 800.00'], $this->figure($html, 'planned'));
        $this->assertStringContainsString('forecast above budget', $html);
        $this->assertStringNotContainsString('over budget', $html);
        $this->assertStringNotContainsString('planned work exceeds budget', $html);
    }

    public function test_the_project_page_marks_planned_work_above_the_budget(): void
    {
        $project = $this->project(1_000_00);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 1_000_01, 'status' => TaskStatus::Done]);

        $html = $this->page($project);

        $this->assertSame(['class' => 'danger', 'text' => 'ETB 1,000.01'], $this->figure($html, 'planned'));
        $this->assertSame(['class' => '', 'text' => 'ETB 0.00'], $this->figure($html, 'forecast'));
        $this->assertStringContainsString('planned work exceeds budget', $html);
        $this->assertStringNotContainsString('over budget', $html);
    }

    // ---- The bar on lists

    public function test_the_bar_says_over_budget_only_when_money_spent_exceeds_the_budget(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 1_500_00, ExpenseStatus::Approved);

        $html = $this->bar($project);

        $this->assertStringContainsString('150% spent', $html);
        $this->assertStringContainsString('150% of budget spent', $html);
        $this->assertStringContainsString('over budget', $html);
        $this->assertStringNotContainsString('planned work exceeds budget', $html);
        $this->assertSegments($html, 100, null);
    }

    public function test_the_bar_says_planned_work_exceeds_budget_only_for_task_estimates(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 100_00, ExpenseStatus::Paid);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 2_000_00]);

        $html = $this->bar($project);

        $this->assertStringContainsString('10% spent', $html);
        $this->assertStringContainsString('planned work exceeds budget', $html);
        $this->assertStringNotContainsString('over budget', $html);
        $this->assertSegments($html, 10, null);
    }

    public function test_the_bar_shows_both_warnings_together(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 1_000_01, ExpenseStatus::Approved);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 1_000_01]);

        $html = $this->bar($project);

        $this->assertStringContainsString('over budget', $html);
        $this->assertStringContainsString('planned work exceeds budget', $html);
    }

    public function test_the_bar_has_no_warning_exactly_at_the_budget(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 1_000_00, ExpenseStatus::Approved);
        Task::factory()->for($project)->create(['estimated_cost_santim' => 1_000_00]);

        $html = $this->bar($project);

        $this->assertStringContainsString('100% spent', $html);
        $this->assertStringNotContainsString('over budget', $html);
        $this->assertStringNotContainsString('planned work exceeds budget', $html);
    }

    public function test_the_bar_shows_pending_money_as_a_second_segment_that_never_overflows(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 250_00, ExpenseStatus::Approved);
        $this->expense($project, 300_50, ExpenseStatus::Submitted);
        $this->expense($project, 999_00, ExpenseStatus::Draft);
        $this->expense($project, 999_00, ExpenseStatus::Rejected);

        $html = $this->bar($project);

        $this->assertSegments($html, 25, 30);
        $this->assertStringContainsString('25% spent', $html);
        $this->assertStringContainsString('ETB 300.50 waiting', $html);
        $this->assertStringContainsString('aria-label="25% of budget spent, 30% waiting for approval"', $html);
        $this->assertStringNotContainsString('over budget', $html);

        // 80% spent and 50% waiting: the pending segment only gets the 20% that is left.
        $this->expense($project, 550_00, ExpenseStatus::Paid);
        $this->expense($project, 199_50, ExpenseStatus::Submitted);

        $html = $this->bar($project);

        $this->assertSegments($html, 80, 20);
        $this->assertStringContainsString('ETB 500.00 waiting', $html);
        $this->assertStringContainsString('aria-label="80% of budget spent, 50% waiting for approval"', $html);
    }

    public function test_the_bar_copes_with_a_project_that_has_no_budget(): void
    {
        $project = $this->project(0);

        $html = $this->bar($project);
        $this->assertSegments($html, 0, null);
        $this->assertStringContainsString('0% spent', $html);
        $this->assertStringNotContainsString('over budget', $html);
        $this->assertStringNotContainsString('planned work exceeds budget', $html);

        // Anything spent without a budget is over budget.
        $this->expense($project, 1, ExpenseStatus::Approved);

        $html = $this->bar($project);
        $this->assertSegments($html, 100, null);
        $this->assertStringContainsString('100% spent', $html);
        $this->assertStringContainsString('over budget', $html);

        $this->page($project);
    }

    public function test_the_lists_show_the_bar_with_its_pending_segment(): void
    {
        $project = $this->project(1_000_00);
        $this->expense($project, 400_00, ExpenseStatus::Approved);
        $this->expense($project, 150_00, ExpenseStatus::Submitted);

        foreach (["/orgs/{$this->organization->id}", "/orgs/{$this->organization->id}/projects"] as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();

            $this->assertSegments($html, 40, 15);
            $this->assertStringContainsString('ETB 150.00 waiting', $html);
        }
    }
}
