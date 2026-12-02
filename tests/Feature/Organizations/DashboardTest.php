<?php

namespace Tests\Feature\Organizations;

use App\Enums\ExpenseStatus;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Organizations\DashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The organization dashboard: where the money stands and what needs the signed-in user. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $admin;

    private User $member;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        // Mid-month, mid-day in Addis Ababa.
        $this->travelTo('2026-12-15 09:00:00');

        $this->admin = User::factory()->create();
        $this->organization = $this->organizationWith($this->admin);
        $this->member = $this->addMember($this->organization, User::factory()->create());
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
    }

    private function project(string $name, int $budget, array $attributes = [], ?Organization $organization = null): Project
    {
        return Project::factory()->for($organization ?? $this->organization)->create(['name' => $name, 'budget_santim' => $budget] + $attributes);
    }

    private function archived(string $name, int $budget): Project
    {
        return $this->project($name, $budget, ['status' => ProjectStatus::Archived, 'archived_at' => now()]);
    }

    private function expense(Project $project, int $santim, ExpenseStatus $status = ExpenseStatus::Approved, array $attributes = []): Expense
    {
        return Expense::factory()->for($project)->status($status)->create(['amount_santim' => $santim] + $attributes);
    }

    private function dashboard(User $user, ?Organization $organization = null): string
    {
        return $this->actingAs($user)
            ->get('/orgs/'.($organization ?? $this->organization)->id.'/dashboard')
            ->assertOk()
            ->getContent();
    }

    /** The part of the page marked data-block="$name", up to the closing tag given. */
    private function block(string $html, string $name, string $end = '</section>'): string
    {
        $start = strpos($html, 'data-block="'.$name.'"');
        $this->assertNotFalse($start, "The page has a {$name} block.");

        return substr($html, $start, strpos($html, $end, $start) - $start);
    }

    private function assertOrder(array $texts, string $html): void
    {
        $position = 0;

        foreach ($texts as $text) {
            $found = strpos($html, $text, $position);
            $this->assertNotFalse($found, "\"{$text}\" is missing or out of order.");
            $position = $found + strlen($text);
        }
    }

    // ---- Who may read

    public function test_every_member_can_read_the_dashboard_and_an_outsider_gets_404(): void
    {
        $this->project('Bole Tower', 1_000_00);

        foreach ([$this->admin, $this->member, $this->viewer] as $user) {
            $this->assertStringContainsString('Bole Tower', $this->dashboard($user));
        }

        $outsider = User::factory()->create();
        $this->organizationWith($outsider);

        $this->actingAs($outsider)->get("/orgs/{$this->organization->id}/dashboard")->assertNotFound()->assertDontSee('Bole Tower');

        auth()->logout();
        $this->get("/orgs/{$this->organization->id}/dashboard")->assertRedirect('/login');
    }

    public function test_an_empty_organization_shows_empty_states(): void
    {
        $html = $this->dashboard($this->viewer);

        foreach ([
            'No projects yet.',
            'No project is over budget.',
            'No project is forecast to go over budget.',
            'None of your expenses is waiting for approval or rejected.',
            'None of your tasks is overdue or due in the next 7 days.',
            'Spending in the last six months',
        ] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $this->assertStringContainsString('No expenses are waiting for approval.', $this->dashboard($this->admin));
    }

    // ---- Totals

    public function test_the_totals_cover_every_project_that_is_not_archived(): void
    {
        $tower = $this->project('Bole Tower', 1_000_000_00);
        $this->expense($tower, 200_000_00);
        $this->expense($tower, 50_000_00, ExpenseStatus::Paid);
        $this->expense($tower, 70_000_00, ExpenseStatus::Submitted);
        $this->expense($tower, 11_111_00, ExpenseStatus::Draft);
        $this->expense($tower, 22_222_00, ExpenseStatus::Rejected);

        $road = $this->project('Entoto Road', 500_000_00, ['status' => ProjectStatus::Planning]);
        $this->expense($road, 600_000_50);
        $this->expense($road, 1_000_25, ExpenseStatus::Submitted);

        $this->project('Finished Clinic', 100_000_00, ['status' => ProjectStatus::Completed]);

        // Archived either way: neither counts anywhere.
        $old = $this->archived('Old Warehouse', 9_000_000_00);
        $this->expense($old, 7_777_00);
        $this->expense($old, 6_666_00, ExpenseStatus::Submitted);
        $stale = $this->project('Stale Depot', 8_000_000_00, ['archived_at' => now()]);
        $this->expense($stale, 5_555_00);

        $html = $this->dashboard($this->admin);
        $totals = $this->block($html, 'totals', '</dl>');

        $this->assertOrder([
            'Total budget', 'ETB 1,600,000.00',
            'Total spent', 'ETB 850,000.50',
            'Total waiting for approval', 'ETB 71,000.25',
            'Total remaining', 'ETB 749,999.50',
            'Active projects', '<dd>1</dd>',
        ], $totals);
        $this->assertStringNotContainsString('danger', $totals);

        foreach (['Old Warehouse', 'Stale Depot', 'ETB 7,777.00', 'ETB 6,666.00', 'ETB 5,555.00', 'ETB 9,000,000.00'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }

        // The approval block counts the same money as the total above it.
        $this->assertStringContainsString('2 expenses are waiting for your decision, ETB 71,000.25 in total.', $html);
    }

    public function test_a_negative_total_remaining_is_marked(): void
    {
        $this->expense($this->project('Bole Tower', 1_000_00), 1_500_00);

        $totals = $this->block($this->dashboard($this->viewer), 'totals', '</dl>');

        $this->assertStringContainsString('<dd class="danger">-ETB 500.00</dd>', $totals);
    }

    // ---- Projects by budget used

    public function test_projects_are_ordered_by_percent_of_budget_used(): void
    {
        $this->expense($this->project('Half Used', 1_000_00), 500_00);
        $this->expense($this->project('Barely Used', 1_000_000_00), 100_000_00);
        $this->expense($this->project('Nearly Gone', 2_000_00), 1_800_00, ExpenseStatus::Paid);
        $this->expense($this->project('Way Over', 100_00), 250_00);
        $this->project('Untouched', 5_000_00);
        // Pending money is not "used" yet.
        $this->expense($this->project('Only Waiting', 1_000_00), 990_00, ExpenseStatus::Submitted);
        $this->expense($this->archived('Old Warehouse', 100_00), 99_00);

        $html = $this->dashboard($this->member);
        $table = substr($html, strpos($html, 'id="dashboard-projects"'), strpos($html, 'id="dashboard-over"') - strpos($html, 'id="dashboard-projects"'));

        $this->assertOrder(['Way Over', 'Nearly Gone', 'Half Used', 'Barely Used'], $table);
        $this->assertStringNotContainsString('Old Warehouse', $html);
        $this->assertOrder(['Way Over', '250% spent', 'over budget', 'Nearly Gone', '90% spent', 'Half Used', '50% spent'], $table);
        $this->assertStringContainsString("/orgs/{$this->organization->id}/projects/".Project::where('name', 'Way Over')->value('id').'"', $table);
        $this->assertStringContainsString('href="'.route('projects.index', $this->organization).'"', $table);
    }

    public function test_only_the_ten_most_used_projects_are_listed(): void
    {
        foreach (range(1, 12) as $n) {
            $this->expense($this->project(sprintf('Site %02d', $n), 1_000_00), $n * 10_00);
        }

        $html = $this->dashboard($this->viewer);

        $this->assertOrder(['Site 12', 'Site 11', 'Site 03'], $html);
        $this->assertStringNotContainsString('Site 02', $html);
        $this->assertStringNotContainsString('Site 01', $html);
        $this->assertStringContainsString('Showing the 10 projects that have used most of their budget, of 12.', $html);
        // The totals still cover all twelve.
        $this->assertStringContainsString('ETB 12,000.00', $this->block($html, 'totals', '</dl>'));
    }

    // ---- Over budget

    public function test_overspent_projects_and_forecast_overruns_are_listed_separately(): void
    {
        $over = $this->project('Way Over', 1_000_00);
        $this->expense($over, 1_250_50);
        Task::factory()->for($over)->create(['estimated_cost_santim' => 400_00]);

        // Spent 600 + 500 of open tasks = 1,100 against 1,000. The done task does not count.
        $risky = $this->project('Heading Over', 1_000_00);
        $this->expense($risky, 600_00);
        Task::factory()->for($risky)->create(['estimated_cost_santim' => 500_00]);
        Task::factory()->for($risky)->create(['estimated_cost_santim' => 900_00, 'status' => TaskStatus::Done]);

        // Exactly on budget, spent and forecast: neither list.
        $exact = $this->project('Right On', 1_000_00);
        $this->expense($exact, 700_00);
        Task::factory()->for($exact)->create(['estimated_cost_santim' => 300_00]);

        // Pending money alone does not put a project over.
        $this->expense($this->project('Only Waiting', 1_000_00), 5_000_00, ExpenseStatus::Submitted);

        $gone = $this->archived('Old Warehouse', 100_00);
        $this->expense($gone, 900_00);

        $html = $this->dashboard($this->viewer);
        $overspent = $this->block($html, 'overspent', '</table>');
        $forecast = $this->block($html, 'forecast', '</table>');

        $this->assertOrder(['Way Over', 'ETB 1,000.00', 'ETB 1,250.50', 'ETB 250.50'], $overspent);
        $this->assertOrder(['Heading Over', 'ETB 1,000.00', 'ETB 600.00', 'ETB 1,100.00', 'ETB 100.00'], $forecast);

        foreach (['Heading Over', 'Right On', 'Only Waiting', 'Old Warehouse'] as $absent) {
            $this->assertStringNotContainsString($absent, $overspent);
        }

        // A project already over budget is not repeated in the forecast list.
        foreach (['Way Over', 'Right On', 'Only Waiting', 'Old Warehouse'] as $absent) {
            $this->assertStringNotContainsString($absent, $forecast);
        }

        $this->assertStringNotContainsString('No project is over budget.', $html);
    }

    // ---- Expenses waiting

    public function test_a_manager_sees_what_is_waiting_for_approval_with_the_oldest_first(): void
    {
        // The expenses module is built separately; stand in for its list route when it is not there.
        if (! Route::has('expenses.index')) {
            Route::get('/orgs/{organization}/expenses', fn () => '')->name('expenses.index');
            Route::getRoutes()->refreshNameLookups();
        }

        $project = $this->project('Bole Tower', 1_000_000_00);

        foreach (range(1, 6) as $n) {
            $this->expense($project, $n * 1_000_00 + 1, ExpenseStatus::Submitted, [
                'vendor' => "Vendor number {$n}",
                'created_by' => $this->member->id,
                'submitted_by' => $this->member->id,
                'submitted_at' => now()->subDays(10 - $n),
            ]);
        }

        $this->expense($project, 50_000_00, ExpenseStatus::Approved, ['vendor' => 'Approved vendor']);
        $this->expense($project, 60_000_00, ExpenseStatus::Draft, ['vendor' => 'Draft vendor']);
        $this->expense($this->archived('Old Warehouse', 1_000_00), 77_000_00, ExpenseStatus::Submitted, ['vendor' => 'Archived vendor']);

        $html = $this->dashboard($this->admin);
        $waiting = $this->block($html, 'waiting');

        $this->assertStringContainsString('6 expenses are waiting for your decision, ETB 21,000.06 in total.', $waiting);
        $this->assertStringContainsString('href="'.url("/orgs/{$this->organization->id}/expenses").'?status=submitted"', $waiting);
        $this->assertOrder(['Vendor number 1', 'Vendor number 2', 'Vendor number 3', 'Vendor number 4', 'Vendor number 5'], $waiting);
        // The page escapes names (an O'Kon shows as O&#039;Kon), so compare with the escaped name.
        $this->assertOrder(['Bole Tower', e($this->member->name), 'ETB 1,000.01'], $waiting);

        foreach (['Vendor number 6', 'Approved vendor', 'Draft vendor', 'Archived vendor'] as $absent) {
            $this->assertStringNotContainsString($absent, $waiting);
        }

        $this->assertStringNotContainsString('data-block="my-expenses"', $html);
    }

    public function test_one_waiting_expense_is_counted_in_the_singular(): void
    {
        $this->expense($this->project('Bole Tower', 1_000_00), 123_45, ExpenseStatus::Submitted);

        $this->assertStringContainsString('1 expense is waiting for your decision, ETB 123.45 in total.', $this->dashboard($this->admin));
    }

    public function test_a_member_sees_only_their_own_waiting_and_rejected_expenses(): void
    {
        $project = $this->project('Bole Tower', 1_000_000_00);
        $mine = ['created_by' => $this->member->id];

        $this->expense($project, 1_111_00, ExpenseStatus::Submitted, $mine + ['vendor' => 'My waiting vendor']);
        $this->expense($project, 2_222_00, ExpenseStatus::Rejected, $mine + ['vendor' => 'My rejected vendor', 'rejection_reason' => 'The receipt is unreadable']);
        $this->expense($project, 3_333_00, ExpenseStatus::Draft, $mine + ['vendor' => 'My draft vendor']);
        $this->expense($project, 4_444_00, ExpenseStatus::Approved, $mine + ['vendor' => 'My approved vendor']);
        $this->expense($project, 5_555_00, ExpenseStatus::Submitted, ['created_by' => $this->admin->id, 'vendor' => 'Somebody else vendor']);
        $this->expense($this->archived('Old Warehouse', 1_000_00), 6_666_00, ExpenseStatus::Rejected, $mine + ['vendor' => 'Archived vendor']);

        $html = $this->dashboard($this->member);
        $block = $this->block($html, 'my-expenses');

        $this->assertOrder(['My rejected vendor', 'Rejected', 'The receipt is unreadable', 'ETB 2,222.00'], $block);
        $this->assertOrder(['My waiting vendor', 'Waiting for approval', 'ETB 1,111.00'], $block);

        foreach (['My draft vendor', 'My approved vendor', 'Somebody else vendor', 'Archived vendor'] as $absent) {
            $this->assertStringNotContainsString($absent, $block);
        }

        // The managers' block, with everyone's expenses, is not for a member.
        $this->assertStringNotContainsString('data-block="waiting"', $html);
        $this->assertStringNotContainsString('waiting for your decision', $html);
        $this->assertStringNotContainsString('Somebody else vendor', $html);

        // A viewer has entered nothing.
        $this->assertStringContainsString('None of your expenses is waiting for approval or rejected.', $this->dashboard($this->viewer));
    }

    // ---- Tasks

    public function test_the_tasks_block_shows_only_my_open_tasks_that_are_overdue_or_due_within_a_week(): void
    {
        $project = $this->project('Bole Tower', 1_000_00);
        $mine = ['assignee_id' => $this->member->id];

        $late = Task::factory()->for($project)->create($mine + ['title' => 'Late pour', 'due_date' => '2026-12-01']);
        Task::factory()->for($project)->create($mine + ['title' => 'Due today', 'due_date' => '2026-12-15', 'status' => TaskStatus::InProgress]);
        Task::factory()->for($project)->create($mine + ['title' => 'Due in a week', 'due_date' => '2026-12-22']);
        Task::factory()->for($project)->create($mine + ['title' => 'Due in eight days', 'due_date' => '2026-12-23']);
        Task::factory()->for($project)->create($mine + ['title' => 'Finished late', 'due_date' => '2026-12-02', 'status' => TaskStatus::Done]);
        Task::factory()->for($project)->create($mine + ['title' => 'Whenever']);
        Task::factory()->for($project)->create(['title' => 'Somebody else late', 'assignee_id' => $this->admin->id, 'due_date' => '2026-12-03']);
        Task::factory()->for($project)->create(['title' => 'Nobody late', 'due_date' => '2026-12-03']);
        Task::factory()->for($this->archived('Old Warehouse', 1_000_00))->create($mine + ['title' => 'Archived late', 'due_date' => '2026-12-04']);

        $block = $this->block($this->dashboard($this->member), 'my-tasks');

        $this->assertOrder(['Late pour', 'Overdue', 'Due today', 'Due in a week'], $block);
        $this->assertStringContainsString("/orgs/{$this->organization->id}/projects/{$project->id}/tasks/{$late->id}\"", $block);

        foreach (['Due in eight days', 'Finished late', 'Whenever', 'Somebody else late', 'Nobody late', 'Archived late'] as $absent) {
            $this->assertStringNotContainsString($absent, $block);
        }

        $this->assertStringContainsString('None of your tasks is overdue or due in the next 7 days.', $this->dashboard($this->viewer));
    }

    public function test_the_tasks_block_lists_at_most_ten_tasks_most_urgent_first(): void
    {
        $project = $this->project('Bole Tower', 1_000_00);

        foreach (range(1, 12) as $n) {
            Task::factory()->for($project)->create(['title' => sprintf('Job %02d', $n), 'assignee_id' => $this->member->id, 'due_date' => now()->subDays(20 - $n)->toDateString()]);
        }

        $block = $this->block($this->dashboard($this->member), 'my-tasks');

        $this->assertOrder(['Job 01', 'Job 02', 'Job 10'], $block);
        $this->assertStringNotContainsString('Job 11', $block);
    }

    // ---- Spending by month

    public function test_spending_is_grouped_by_calendar_month_for_the_last_six_months(): void
    {
        $project = $this->project('Bole Tower', 1_000_000_00);
        $on = fn (string $date) => ['spent_on' => $date];

        $this->expense($project, 9_999_00, ExpenseStatus::Approved, $on('2026-06-30'));  // the day before the window
        $this->expense($project, 1_000_00, ExpenseStatus::Approved, $on('2026-07-01'));  // its first day
        $this->expense($project, 2_000_00, ExpenseStatus::Paid, $on('2026-08-31'));      // last day of August
        $this->expense($project, 3_000_50, ExpenseStatus::Approved, $on('2026-09-01'));  // first day of September
        $this->expense($project, 4_444_00, ExpenseStatus::Submitted, $on('2026-10-10')); // not spent yet
        $this->expense($project, 3_333_00, ExpenseStatus::Rejected, $on('2026-10-11'));
        $this->expense($project, 2_222_00, ExpenseStatus::Draft, $on('2026-10-12'));
        // Nothing at all in November.
        $corrected = $this->expense($project, 500_25, ExpenseStatus::Approved, $on('2026-12-15'));
        $this->expense($project, 100_00, ExpenseStatus::Paid, $on('2026-12-31'));
        $this->expense($project, -50_00, ExpenseStatus::Approved, $on('2026-12-15') + ['corrects_id' => $corrected->id]); // a correction
        $this->expense($this->archived('Old Warehouse', 1_000_00), 8_888_00, ExpenseStatus::Approved, $on('2026-11-11'));

        $foreign = $this->project('Foreign Tower', 1_000_00, [], Organization::factory()->create());
        $this->expense($foreign, 7_777_00, ExpenseStatus::Approved, $on('2026-11-12'));

        $months = (new DashboardData($this->organization, $this->admin))->spendingByMonth();

        $this->assertSame([
            '2026-07' => 1_000_00,
            '2026-08' => 2_000_00,
            '2026-09' => 3_000_50,
            '2026-10' => 0,
            '2026-11' => 0,
            '2026-12' => 550_25,
        ], array_column($months, 'amount', 'month'));

        $chart = $this->block($this->dashboard($this->viewer), 'months');

        $this->assertOrder([
            'Jul 2026', 'ETB 1,000.00',
            'Aug 2026', 'ETB 2,000.00',
            'Sep 2026', 'height: 100%', 'ETB 3,000.50',
            'Oct 2026', 'height: 0%', 'ETB 0.00',
            'Nov 2026', 'height: 0%', 'ETB 0.00',
            'Dec 2026', 'height: 18%', 'ETB 550.25',
        ], $chart);
        $this->assertStringNotContainsString('Jun 2026', $chart);
        $this->assertSame(6, substr_count($chart, 'data-month='));
    }

    public function test_this_month_is_the_organizations_month_not_the_servers(): void
    {
        // 22:00 UTC on 31 December is already 1 January in Addis Ababa.
        $this->travelTo('2026-12-31 22:00:00');

        // Read back from the database, as a request does, so the time zone is loaded.
        $months = (new DashboardData($this->organization->fresh(), $this->admin))->spendingByMonth();

        $this->assertSame(['2026-08', '2026-09', '2026-10', '2026-11', '2026-12', '2027-01'], array_column($months, 'month'));
    }

    // ---- Isolation and cost

    public function test_another_organizations_data_never_appears(): void
    {
        // The member belongs to both organizations: only the URL decides which data is shown.
        $bole = $this->organizationWith($this->member);
        $foreign = $this->project('Foreign Tower', 4_321_00, [], $bole);
        $this->expense($foreign, 8_765_00, ExpenseStatus::Approved, ['spent_on' => '2026-12-01']);
        $this->expense($foreign, 1_357_00, ExpenseStatus::Submitted, ['created_by' => $this->member->id, 'vendor' => 'Foreign vendor']);
        Task::factory()->for($foreign)->create(['title' => 'Foreign late task', 'assignee_id' => $this->member->id, 'due_date' => '2026-12-01', 'estimated_cost_santim' => 9_000_00]);

        $this->project('Home Tower', 1_000_00);

        foreach ([$this->member, $this->admin, $this->viewer] as $user) {
            $html = $this->dashboard($user);

            $this->assertStringContainsString('Home Tower', $html);

            foreach (['Foreign', 'ETB 4,321.00', 'ETB 8,765.00', 'ETB 1,357.00'] as $absent) {
                $this->assertStringNotContainsString($absent, $html);
            }
        }

        // And the other way round.
        $html = $this->dashboard($this->member, $bole);
        $this->assertStringContainsString('Foreign Tower', $html);
        $this->assertStringContainsString('Foreign late task', $html);
        $this->assertStringNotContainsString('Home Tower', $html);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_projects(): void
    {
        $fill = function (int $from, int $to): void {
            foreach (range($from, $to) as $n) {
                $project = $this->project("Site {$n}", 1_000_00);
                $this->expense($project, $n * 40_00, ExpenseStatus::Approved, ['spent_on' => now()->subMonths($n % 6)->toDateString()]);
                $this->expense($project, 10_00, ExpenseStatus::Submitted, ['created_by' => $this->member->id, 'submitted_by' => $this->member->id, 'submitted_at' => now()]);
                Task::factory()->for($project)->create(['assignee_id' => $this->admin->id, 'due_date' => '2026-12-10', 'estimated_cost_santim' => 900_00]);
            }
        };

        $count = function (User $user): int {
            $queries = 0;
            DB::listen(function () use (&$queries) {
                $queries++;
            });

            $this->dashboard($user);
            DB::getEventDispatcher()->forget('Illuminate\Database\Events\QueryExecuted');

            return $queries;
        };

        $fill(1, 3);
        $few = ['admin' => $count($this->admin), 'member' => $count($this->member)];

        $fill(4, 30);
        $many = ['admin' => $count($this->admin), 'member' => $count($this->member)];

        $this->assertSame($few, $many, 'The dashboard runs the same queries for 3 projects as for 30.');
        $this->assertLessThan(30, $many['admin']);
    }
}
