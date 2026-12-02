<?php

namespace Tests\Feature\Budget;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Budget\Budget;
use App\Support\Budget\BudgetAlerts;
use App\Support\Budget\BudgetFigures;
use App\Support\Notifications\Notifier;
use App\Support\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The money rules, tested below the screens: budgets, expenses, figures and alerts. */
class BudgetRulesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create());
        $this->project = Project::factory()->for($this->organization)->create(['budget_santim' => 1_000_000_00]);
    }

    private function category(string $name): BudgetCategory
    {
        return $this->organization->budgetCategories()->where('name', $name)->sole();
    }

    private function expense(int $santim, ExpenseStatus $status = ExpenseStatus::Draft, ?string $category = null, ?User $by = null): Expense
    {
        $expense = Expense::factory()->for($this->project)->status($status)->create([
            'amount_santim' => $santim,
            'budget_category_id' => $this->category($category ?? 'Other')->id,
        ]);

        if ($status !== ExpenseStatus::Draft) {
            $expense->forceFill(['submitted_by' => ($by ?? $this->member)->id, 'submitted_at' => now()])->save();
        }

        return $expense;
    }

    private function assertRefused(callable $work, string $field): void
    {
        try {
            $work();
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());

            return;
        }

        $this->fail('The rule was not enforced.');
    }

    // ---- Budgets

    public function test_a_new_organization_has_the_standard_categories_and_a_new_project_a_baseline(): void
    {
        $this->assertSame(BudgetCategory::DEFAULTS, $this->organization->budgetCategories()->pluck('name')->all());

        $revision = $this->project->revisions()->sole();
        $this->assertSame([1, 1_000_000_00, 'Initial budget'], [$revision->version, $revision->total_santim, $revision->reason]);
        $this->assertEquals([['category_id' => $this->category('Other')->id, 'category' => 'Other', 'amount_santim' => 1_000_000_00]], $revision->lines);
        $this->assertSame(1_000_000_00, (int) $this->project->budgetLines()->sum('amount_santim'));
    }

    public function test_revising_by_category_keeps_the_total_equal_to_the_lines_and_records_a_version(): void
    {
        $labour = $this->category('Labour');
        $materials = $this->category('Materials');

        $revision = Budget::revise($this->project, [$labour->id => 400_000_00, $materials->id => 350_000_00], 'Client approved a smaller scope', $this->admin);

        $this->project->refresh();
        $this->assertSame([2, 750_000_00], [$revision->version, $revision->total_santim]);
        $this->assertSame([750_000_00, 2], [$this->project->budget_santim, $this->project->budget_version]);
        $this->assertSame(750_000_00, (int) $this->project->budgetLines()->sum('amount_santim'));
        $this->assertSame(0, $this->project->budgetLines()->where('budget_category_id', $this->category('Other')->id)->count());

        // The baseline is untouched.
        $this->assertSame(1_000_000_00, $this->project->revisions()->where('version', 1)->sole()->total_santim);

        $audit = AuditEvent::where('action', 'budget.revised')->sole();
        $this->assertSame([0, 400_000_00], $audit->changes['Labour']);
        $this->assertSame([1_000_000_00, 0], $audit->changes['Other']);
        $this->assertSame('Client approved a smaller scope', $audit->changes['reason']);
    }

    public function test_a_budget_cannot_be_negative_or_use_another_organizations_category(): void
    {
        $foreign = Organization::factory()->create()->budgetCategories()->first();

        $this->assertRefused(fn () => Budget::revise($this->project, [$this->category('Labour')->id => -1]), 'budget');
        $this->assertRefused(fn () => Budget::revise($this->project, [$foreign->id => 100]), 'budget');

        $this->assertSame(1_000_000_00, $this->project->fresh()->budget_santim);
        $this->assertSame(1, $this->project->revisions()->count());
    }

    public function test_changing_the_total_on_the_project_adjusts_the_other_category(): void
    {
        Budget::revise($this->project, [$this->category('Labour')->id => 600_000_00, $this->category('Other')->id => 400_000_00]);

        $this->project->update(['budget_santim' => 900_000_00]);

        $this->assertSame(300_000_00, $this->project->budgetLines()->where('budget_category_id', $this->category('Other')->id)->value('amount_santim'));
        $this->assertSame(900_000_00, (int) $this->project->budgetLines()->sum('amount_santim'));
        $this->assertSame(3, $this->project->fresh()->budget_version);

        // Below what the named categories already hold: refused, and nothing changes.
        $this->assertRefused(fn () => DB::transaction(fn () => $this->project->update(['budget_santim' => 500_000_00])), 'budget');
        $this->assertSame(900_000_00, (int) $this->project->budgetLines()->sum('amount_santim'));
    }

    public function test_the_database_refuses_a_line_from_another_organizations_category(): void
    {
        $foreign = Organization::factory()->create()->budgetCategories()->first();

        $this->expectException(QueryException::class);

        DB::table('budget_lines')->insert([
            'organization_id' => $this->organization->id, 'project_id' => $this->project->id,
            'budget_category_id' => $foreign->id, 'amount_santim' => 1,
        ]);
    }

    // ---- Expenses

    public function test_only_approved_and_paid_expenses_count_as_spent(): void
    {
        $this->expense(10_000_00);
        $this->expense(20_000_00, ExpenseStatus::Submitted);
        $this->expense(40_000_00, ExpenseStatus::Approved, 'Labour');
        $this->expense(80_000_00, ExpenseStatus::Paid, 'Materials');
        $this->expense(160_000_00, ExpenseStatus::Rejected);
        Task::factory()->for($this->project)->create(['estimated_cost_santim' => 300_000_00, 'status' => TaskStatus::Done]);
        Task::factory()->for($this->project)->create(['estimated_cost_santim' => 500_000_00]);

        $figures = BudgetFigures::forProject($this->project);

        $this->assertSame(1_000_000_00, $figures->budget);
        $this->assertSame(120_000_00, $figures->actual);
        $this->assertSame(20_000_00, $figures->pending);
        $this->assertSame(800_000_00, $figures->planned);
        $this->assertSame(880_000_00, $figures->remaining());
        $this->assertSame(620_000_00, $figures->forecast(), 'actual + tasks not yet done');
        $this->assertSame(12, $figures->percentUsed());
        $this->assertFalse($figures->isOverspent());

        $labour = collect($figures->categories)->firstWhere('category', 'Labour');
        $this->assertSame([0, 40_000_00, -40_000_00], [$labour['budget'], $labour['actual'], $labour['remaining']]);

        // The same totals on the project lists.
        $listed = Project::withCostTotals()->find($this->project->id);
        $this->assertSame([120_000_00, 20_000_00, 800_000_00], [$listed->spent(), $listed->pending(), $listed->committed()]);
    }

    public function test_an_expense_moves_through_submit_approve_and_paid_with_an_audit_trail(): void
    {
        $expense = $this->expense(500_00);

        ExpenseWorkflow::submit($expense, $this->member);
        $this->assertSame(ExpenseStatus::Submitted, $expense->status);
        $this->assertSame($this->member->id, $expense->submitted_by);

        ExpenseWorkflow::approve($expense, $this->admin);
        $this->assertSame([ExpenseStatus::Approved, $this->admin->id], [$expense->status, $expense->decided_by]);

        ExpenseWorkflow::markPaid($expense, $this->admin);
        $this->assertSame(ExpenseStatus::Paid, $expense->fresh()->status);
        $this->assertNotNull($expense->fresh()->paid_at);

        $this->assertSame(['expense.submitted', 'expense.approved', 'expense.paid'], AuditEvent::where('subject_type', 'expense')->orderBy('id')->pluck('action')->all());
    }

    public function test_steps_cannot_be_skipped_or_repeated(): void
    {
        $draft = $this->expense(500_00);
        $approved = $this->expense(500_00, ExpenseStatus::Approved);

        $this->assertRefused(fn () => ExpenseWorkflow::approve($draft, $this->admin), 'expense');
        $this->assertRefused(fn () => ExpenseWorkflow::markPaid($draft, $this->admin), 'expense');
        $this->assertRefused(fn () => ExpenseWorkflow::reject($draft, $this->admin, 'no'), 'expense');
        $this->assertRefused(fn () => ExpenseWorkflow::submit($approved, $this->member), 'expense');
        $this->assertRefused(fn () => ExpenseWorkflow::approve($approved, $this->admin), 'expense');

        $this->assertSame([ExpenseStatus::Draft, ExpenseStatus::Approved], [$draft->fresh()->status, $approved->fresh()->status]);
    }

    public function test_a_rejection_needs_a_reason_and_the_expense_can_be_submitted_again(): void
    {
        $expense = $this->expense(500_00, ExpenseStatus::Submitted);

        $this->assertRefused(fn () => ExpenseWorkflow::reject($expense, $this->admin, '  '), 'rejection_reason');

        ExpenseWorkflow::reject($expense, $this->admin, 'The receipt is unreadable');
        $this->assertSame([ExpenseStatus::Rejected, 'The receipt is unreadable'], [$expense->status, $expense->rejection_reason]);
        $this->assertSame(0, BudgetFigures::forProject($this->project)->pending);

        ExpenseWorkflow::submit($expense, $this->member);
        $this->assertSame([ExpenseStatus::Submitted, null, null], [$expense->status, $expense->rejection_reason, $expense->decided_by]);
    }

    public function test_nobody_approves_their_own_expense_unless_they_are_the_only_approver(): void
    {
        $own = $this->expense(500_00, ExpenseStatus::Submitted, by: $this->admin);

        $this->assertRefused(fn () => ExpenseWorkflow::approve($own, $this->admin), 'expense');
        $this->assertSame(ExpenseStatus::Submitted, $own->fresh()->status);

        // With a single manager there is nobody else to ask: allowed, and flagged.
        $solo = Organization::factory()->create();
        $only = $this->addMember($solo, User::factory()->create(), Role::Owner);
        $expense = Expense::factory()->for(Project::factory()->for($solo))->submitted()->create();
        $expense->forceFill(['submitted_by' => $only->id])->save();

        ExpenseWorkflow::approve($expense, $only);

        $this->assertSame(ExpenseStatus::Approved, $expense->status);
        $this->assertTrue(AuditEvent::where('organization_id', $solo->id)->where('action', 'expense.approved')->sole()->changes['self_approved']);
    }

    public function test_a_large_expense_needs_a_receipt_before_it_can_be_submitted(): void
    {
        $small = $this->expense(1_000_00);
        $large = $this->expense(1_000_01);

        ExpenseWorkflow::submit($small, $this->member);
        $this->assertRefused(fn () => ExpenseWorkflow::submit($large, $this->member), 'receipt');

        $large->attachments()->create([
            'organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'disk' => 'local',
            'path' => 'org-1/receipt.pdf', 'original_name' => 'receipt.pdf', 'mime' => 'application/pdf', 'size_bytes' => 10,
        ]);

        ExpenseWorkflow::submit($large, $this->member);
        $this->assertSame(ExpenseStatus::Submitted, $large->status);
    }

    public function test_an_approved_expense_is_put_right_with_a_correction_not_an_edit(): void
    {
        $expense = $this->expense(10_000_00, ExpenseStatus::Approved);

        $correction = ExpenseWorkflow::correct($expense, $this->admin, -2_500_00, 'Supplier refunded part of it');

        $this->assertSame([-2_500_00, ExpenseStatus::Approved, $expense->id], [$correction->amount_santim, $correction->status, $correction->corrects_id]);
        $this->assertSame(10_000_00, $expense->fresh()->amount_santim, 'The original stays as it was.');
        $this->assertSame(7_500_00, BudgetFigures::forProject($this->project)->actual);

        $this->assertRefused(fn () => ExpenseWorkflow::correct($expense, $this->admin, -7_500_01, 'Too much'), 'amount');
        $this->assertRefused(fn () => ExpenseWorkflow::correct($expense, $this->admin, 0, 'Nothing'), 'amount');
        $this->assertRefused(fn () => ExpenseWorkflow::correct($expense, $this->admin, 100, ''), 'amount');
        $this->assertRefused(fn () => ExpenseWorkflow::correct($correction, $this->admin, 100, 'A correction of a correction'), 'expense');
        $this->assertRefused(fn () => ExpenseWorkflow::correct($this->expense(100), $this->admin, 100, 'Not approved yet'), 'expense');
        $this->assertRefused(fn () => ExpenseWorkflow::markPaid($correction, $this->admin), 'expense');

        $this->assertSame(7_500_00, BudgetFigures::forProject($this->project)->actual);
    }

    public function test_the_database_refuses_a_zero_or_negative_expense_that_is_not_a_correction(): void
    {
        foreach ([0, -500] as $amount) {
            try {
                DB::transaction(fn () => $this->expense($amount));
                $this->fail("An expense of {$amount} was saved.");
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->getCode());
            }
        }
    }

    // ---- Alerts

    public function test_budget_alerts_go_out_once_at_80_and_100_percent_and_again_after_a_revision(): void
    {
        $approve = function (int $santim): array {
            $expense = $this->expense($santim, ExpenseStatus::Submitted);
            ExpenseWorkflow::approve($expense, $this->admin);

            return DB::table('budget_alerts')->where('project_id', $this->project->id)->orderBy('threshold')->pluck('threshold')->all();
        };

        $this->assertSame([], $approve(799_999_99), 'Just under 80%.');
        $this->assertSame([80], $approve(1));
        $this->assertSame([80], $approve(100_000_00), 'Still below 100%: nothing new.');
        $this->assertSame([80, 100], $approve(100_000_00));
        $this->assertSame([], BudgetAlerts::check($this->project->fresh()), 'Checking again sends nothing.');

        // The owner and admin were told; the member who entered the expenses was not.
        $this->assertSame(2, $this->owner->notifications()->where('data->event', 'budget_alert')->count());
        $this->assertSame(2, $this->admin->notifications()->where('data->event', 'budget_alert')->count());
        $this->assertSame(0, $this->member->notifications()->where('data->event', 'budget_alert')->count());

        // A bigger budget is a new revision: the 80% alert can fire again for it.
        Budget::revise($this->project, [$this->category('Other')->id => 1_200_000_00], 'Extra funding');
        $this->assertSame([80], BudgetAlerts::check($this->project->fresh()));
    }

    public function test_people_are_told_about_submissions_and_decisions(): void
    {
        $expense = $this->expense(500_00);

        ExpenseWorkflow::submit($expense, $this->member);
        $this->assertSame(1, $this->owner->notifications()->where('data->event', 'expense_submitted')->count());
        $this->assertSame(1, $this->admin->notifications()->where('data->event', 'expense_submitted')->count());
        $this->assertSame(0, $this->member->notifications()->count());

        ExpenseWorkflow::approve($expense, $this->admin);
        $decided = $this->member->notifications()->where('data->event', 'expense_decided')->sole();
        $this->assertStringContainsString('approved your expense', Notifier::text($decided->data));
    }

    public function test_expenses_and_budgets_are_invisible_to_another_organization_in_the_database(): void
    {
        $this->expense(500_00, ExpenseStatus::Approved);
        $other = Organization::factory()->create();

        Tenant::set($other);

        foreach (['expenses', 'budget_lines', 'budget_revisions'] as $table) {
            $this->assertSame(0, DB::table($table)->where('project_id', $this->project->id)->count(), $table);
        }

        $this->assertSame(BudgetCategory::DEFAULTS, DB::table('budget_categories')->orderBy('position')->pluck('name')->all(), 'Only its own categories.');
    }
}
