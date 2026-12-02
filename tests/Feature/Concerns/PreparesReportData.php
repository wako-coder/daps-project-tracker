<?php

namespace Tests\Feature\Concerns;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\ExpenseStatus;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Budget\Budget;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;

/**
 * The prepared data every report test works on. "Today" is 20 March 2026.
 *
 * Organization "Entoto", project "Bole Office" (BOR):
 *
 *   Budget   revision 1 (baseline): Other 500,000.00
 *            revision 2 (current):  Labour 300,000.00 + Materials 250,000.50 = 550,000.50
 *
 *   Expenses                                     santim
 *     A  5 Mar  Labour     approved            12,000,000   vendor is a formula attempt
 *     B 10 Mar  Materials  paid                 8,050,025   vendor in Amharic
 *     C 12 Mar  Materials  submitted            1,000,000
 *     D 13 Mar  Labour     rejected               700,000
 *     E 14 Mar  Labour     draft                  300,000
 *     F 20 Mar  Labour     correction of A     -2,000,000   (approved)
 *
 *     spent   = A + B + F          = 18,050,025  (ETB 180,500.25)
 *     waiting = C                  =  1,000,000
 *     remaining = 55,000,050 - 18,050,025 = 36,950,025
 *     percent used = floor(18,050,025 * 100 / 55,000,050) = 32
 *
 *   Tasks                          estimate (santim)   due
 *     1 done                          10,000,000       1 Mar
 *     2 in progress                    5,000,001      15 Mar
 *     3 to do                          3,000,000      10 Apr
 *     4 done                           2,000,000      none
 *     5 in progress                    1,000,000      none
 *     6 to do                            500,000      20 Mar
 *
 *     planned  = all six = 21,500,001
 *     forecast = spent + tasks not done (2, 3, 5, 6 = 9,500,001) = 27,550,026
 *
 * Project "Arada Shop" (ARA): budget 100,000.00, one approved expense of
 * 150,000.00 on 8 Mar (overspent). Project "Old Depot" (OLD): archived,
 * budget 10,000.00.
 *
 * Organization "Rival" has a project, a category and an approved expense of
 * its own, all with "Secret Rival" in their names.
 */
trait PreparesReportData
{
    protected Organization $organization;

    protected User $owner;

    protected User $member;

    protected User $viewer;

    protected Project $project;

    protected Project $arada;

    protected Expense $expenseA;

    protected Organization $rival;

    protected User $rivalAdmin;

    protected Project $rivalProject;

    protected function prepareReportData(): void
    {
        Carbon::setTestNow('2026-03-20 09:00:00');

        $this->organization = Organization::factory()->create(['name' => 'Entoto']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(['name' => 'Abebe Owner']), Role::Owner);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Marta Member']));
        $this->viewer = $this->addMember($this->organization, User::factory()->create(['name' => 'Vera Viewer']), Role::Viewer);

        $this->project = Project::factory()->for($this->organization)->create([
            'name' => 'Bole Office', 'code' => 'BOR', 'budget_santim' => 500_000_00, 'manager_id' => $this->owner->id,
            'client_name' => 'Addis Bank', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30',
        ]);
        Budget::revise($this->project, [$this->category('Labour')->id => 300_000_00, $this->category('Materials')->id => 250_000_50], 'Re-planned by category', $this->owner);

        $this->expenseA = $this->expense($this->project, ExpenseStatus::Approved, 'Labour', 120_000_00, '2026-03-05', ['vendor' => '=HYPERLINK("http://evil.example")', 'reference_no' => 'INV-1', 'description' => 'Site labour']);
        $this->expense($this->project, ExpenseStatus::Paid, 'Materials', 80_500_25, '2026-03-10', ['vendor' => 'ደረጃ ሲሚንቶ', 'reference_no' => 'INV-2']);
        $this->expense($this->project, ExpenseStatus::Submitted, 'Materials', 10_000_00, '2026-03-12', ['vendor' => 'Waiting Vendor']);
        $this->expense($this->project, ExpenseStatus::Rejected, 'Labour', 7_000_00, '2026-03-13', ['vendor' => 'Rejected Vendor']);
        $this->expense($this->project, ExpenseStatus::Draft, 'Labour', 3_000_00, '2026-03-14', ['vendor' => 'Draft Vendor']);
        ExpenseWorkflow::correct($this->expenseA, $this->owner, -20_000_00, 'Invoice overstated');

        $this->task(TaskStatus::Done, 100_000_00, '2026-03-01', 'Foundations');
        $this->task(TaskStatus::InProgress, 50_000_01, '2026-03-15', 'Walls');
        $this->task(TaskStatus::Todo, 30_000_00, '2026-04-10', 'Roof');
        $this->task(TaskStatus::Done, 20_000_00, null, 'Survey');
        $this->task(TaskStatus::InProgress, 10_000_00, null, 'Permits');
        $this->task(TaskStatus::Todo, 5_000_00, '2026-03-20', 'Fence');

        $this->arada = Project::factory()->for($this->organization)->create(['name' => 'Arada Shop', 'code' => 'ARA', 'budget_santim' => 100_000_00]);
        $this->expense($this->arada, ExpenseStatus::Approved, 'Other', 150_000_00, '2026-03-08', ['vendor' => 'Arada Vendor']);

        Project::factory()->for($this->organization)->create(['name' => 'Old Depot', 'code' => 'OLD', 'budget_santim' => 10_000_00, 'status' => ProjectStatus::Archived]);

        $this->rival = Organization::factory()->create(['name' => 'Secret Rival Org']);
        $this->rivalAdmin = $this->addMember($this->rival, User::factory()->create(['name' => 'Secret Rival Admin']), Role::Admin);
        $this->rivalProject = Project::factory()->for($this->rival)->create(['name' => 'Secret Rival Project', 'code' => 'SRP', 'budget_santim' => 77_777_00]);
        $this->rival->budgetCategories()->create(['name' => 'Secret Rival Category', 'position' => 50]);
        Expense::factory()->for($this->rivalProject)->approved()->create([
            'amount_santim' => 99_999_00, 'spent_on' => '2026-03-06', 'vendor' => 'Secret Rival Vendor',
            'budget_category_id' => $this->rival->budgetCategories()->where('name', 'Secret Rival Category')->value('id'),
        ]);
        Task::factory()->for($this->rivalProject)->create(['title' => 'Secret Rival Task', 'estimated_cost_santim' => 55_555_00]);
    }

    protected function category(string $name, ?Organization $organization = null): BudgetCategory
    {
        return ($organization ?? $this->organization)->budgetCategories()->where('name', $name)->sole();
    }

    protected function expense(Project $project, ExpenseStatus $status, string $category, int $santim, string $date, array $more = []): Expense
    {
        $decided = in_array($status, [ExpenseStatus::Approved, ExpenseStatus::Paid, ExpenseStatus::Rejected], true);

        return Expense::factory()->for($project)->status($status)->create($more + [
            'amount_santim' => $santim,
            'spent_on' => $date,
            'budget_category_id' => $this->category($category)->id,
            'created_by' => $this->member->id,
            'decided_by' => $decided ? $this->owner->id : null,
        ]);
    }

    protected function task(TaskStatus $status, int $santim, ?string $due, string $title): Task
    {
        return Task::factory()->for($this->project)->create(['title' => $title, 'status' => $status, 'estimated_cost_santim' => $santim, 'due_date' => $due]);
    }

    /**
     * Every sheet of an Excel file, as rows of cell values.
     *
     * @return array<string, list<list<mixed>>>
     */
    protected function readXlsx(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            $sheets[$sheet->getName()] = $rows;
        }

        $reader->close();

        return $sheets;
    }

    /** The first row whose first cell is $label. */
    protected function rowStarting(array $rows, string $label): array
    {
        foreach ($rows as $row) {
            if (($row[0] ?? null) === $label) {
                return $row;
            }
        }

        $this->fail("No row starts with \"{$label}\".");
    }

    protected function reportUrl(string $type, array $query = [], ?Organization $organization = null): string
    {
        return route('reports.show', [$organization ?? $this->organization, $type] + $query);
    }
}
