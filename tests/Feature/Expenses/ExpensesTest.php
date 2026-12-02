<?php

namespace Tests\Feature\Expenses;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Models\Attachment;
use App\Models\AuditEvent;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Entering, editing and deleting expenses, their receipts, and the workflow buttons. */
class ExpensesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private Project $project;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = config('tracker.attachments_disk');
        Storage::fake($this->disk);

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Admin']), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Dawit Bekele']), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Office', 'budget_santim' => 1_000_000_00]);
    }

    private function org(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}{$path}";
    }

    private function storeUrl(?Project $project = null): string
    {
        return $this->org('/projects/'.($project ?? $this->project)->id.'/expenses');
    }

    private function url(Expense $expense, string $suffix = ''): string
    {
        return $this->org("/expenses/{$expense->id}{$suffix}");
    }

    private function category(string $name = 'Materials'): BudgetCategory
    {
        return $this->organization->budgetCategories()->where('name', $name)->sole();
    }

    /** A valid form, below the amount that needs a receipt (1,000 birr by default). */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'amount' => '850.50',
            'spent_on' => today()->subDay()->toDateString(),
            'budget_category_id' => $this->category()->id,
            'vendor' => 'Merkato Cement',
            'reference_no' => 'FS-0042',
            'description' => 'Twenty bags of cement',
            'action' => 'draft',
        ];
    }

    private function receipt(string $name = 'receipt.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 120, 'application/pdf');
    }

    /** An expense as it would be after the screens: entered by $by, and submitted by them when past draft. */
    private function expense(int $santim = 500_00, ExpenseStatus $status = ExpenseStatus::Draft, ?User $by = null, ?Project $project = null): Expense
    {
        $by ??= $this->member;
        $expense = Expense::factory()->for($project ?? $this->project)->status($status)->create(['amount_santim' => $santim, 'vendor' => 'Merkato Cement']);
        $expense->forceFill(['created_by' => $by->id] + ($status === ExpenseStatus::Draft ? [] : ['submitted_by' => $by->id, 'submitted_at' => now()]))->save();

        return $expense;
    }

    private function attach(Expense $expense, ?User $by = null): Attachment
    {
        $path = "org-{$expense->organization_id}/expenses/{$expense->id}/".uniqid().'.pdf';
        Storage::disk($this->disk)->put($path, 'receipt');

        return $expense->attachments()->create([
            'organization_id' => $expense->organization_id, 'project_id' => $expense->project_id, 'uploaded_by' => ($by ?? $this->member)->id,
            'disk' => $this->disk, 'path' => $path, 'original_name' => 'receipt.pdf', 'mime' => 'application/pdf', 'size_bytes' => 7,
        ]);
    }

    // ---- Entering -------------------------------------------------------

    public function test_every_writer_can_enter_a_draft_and_a_viewer_cannot(): void
    {
        foreach ([$this->owner, $this->admin, $this->member] as $user) {
            $this->actingAs($user)->get($this->storeUrl().'/create')->assertOk()->assertSee('Save draft')->assertSee('Save and submit')->assertSee('inputmode="decimal"', false);

            $this->actingAs($user)->post($this->storeUrl(), $this->form())->assertSessionHasNoErrors()->assertRedirect();

            $expense = Expense::latest('id')->firstOrFail();
            $this->assertSame($user->id, $expense->created_by);
            $this->assertSame(ExpenseStatus::Draft, $expense->status);
            $this->assertSame(850_50, $expense->amount_santim);
            $this->assertSame($this->project->id, $expense->project_id);
            $this->assertSame($this->organization->id, $expense->organization_id);
            $this->assertSame($this->category()->id, $expense->budget_category_id);
            $this->assertSame('FS-0042', $expense->reference_no);
            $this->assertNull($expense->submitted_at);
        }

        $this->actingAs($this->viewer)->get($this->storeUrl().'/create')->assertForbidden();
        $this->actingAs($this->viewer)->post($this->storeUrl(), $this->form())->assertForbidden();

        $this->assertSame(3, Expense::count());
        $this->assertSame(3, AuditEvent::where('action', 'expense.created')->count());
    }

    public function test_ownership_and_status_never_come_from_the_form(): void
    {
        $other = Project::factory()->for($this->organization)->create();

        $this->actingAs($this->member)->post($this->storeUrl(), $this->form([
            'project_id' => $other->id, 'created_by' => $this->admin->id, 'status' => 'approved', 'organization_id' => 999, 'decided_by' => $this->admin->id,
        ]))->assertRedirect();

        $expense = Expense::sole();
        $this->assertSame($this->project->id, $expense->project_id);
        $this->assertSame($this->member->id, $expense->created_by);
        $this->assertSame(ExpenseStatus::Draft, $expense->status);
        $this->assertNull($expense->decided_by);
    }

    public function test_the_form_is_validated(): void
    {
        $archived = $this->category('Transport');
        $archived->forceFill(['archived_at' => now()])->save();

        $elsewhere = Organization::factory()->create();
        $foreignCategory = $elsewhere->budgetCategories()->firstOrFail();
        $otherProject = Project::factory()->for($this->organization)->create();
        $otherTask = Task::factory()->for($otherProject)->create();
        $foreignTask = Task::factory()->for(Project::factory()->for($elsewhere)->create())->create();

        $bad = [
            'amount' => ['', '0', '0.00', '-5', '12.345', '1,500', 'abc', '1e3'],
            'spent_on' => ['', 'tomorrow', today()->addDays(2)->toDateString(), '2026-02-31'],
            'budget_category_id' => ['', 'x', $archived->id, $foreignCategory->id, 999999],
            'task_id' => [$otherTask->id, $foreignTask->id, 'x'],
            'vendor' => [str_repeat('v', 256)],
            'reference_no' => [str_repeat('r', 101)],
            'description' => [str_repeat('d', 2001)],
        ];

        foreach ($bad as $field => $values) {
            foreach ($values as $value) {
                $this->actingAs($this->member)->from($this->storeUrl().'/create')
                    ->post($this->storeUrl(), $this->form([$field => $value]))
                    ->assertRedirect($this->storeUrl().'/create')
                    ->assertSessionHasErrors($field);
            }
        }

        $this->assertSame(0, Expense::count());

        // A task of this project is accepted.
        $task = Task::factory()->for($this->project)->create();
        $this->actingAs($this->member)->post($this->storeUrl(), $this->form(['task_id' => $task->id]))->assertSessionHasNoErrors();
        $this->assertSame($task->id, Expense::sole()->task_id);
    }

    public function test_the_create_form_preselects_a_task_of_this_project_only(): void
    {
        $task = Task::factory()->for($this->project)->create(['title' => 'Pour the slab']);
        $otherTask = Task::factory()->for(Project::factory()->for($this->organization)->create())->create(['title' => 'Paint another building']);

        $this->actingAs($this->member)->get($this->storeUrl()."/create?task={$task->id}")
            ->assertOk()->assertSee('value="'.$task->id.'" selected', false);

        $this->actingAs($this->member)->get($this->storeUrl()."/create?task={$otherTask->id}")
            ->assertOk()->assertDontSee('Paint another building'); // (Its id may equal some other option's, so the title is checked.)
    }

    public function test_save_and_submit_below_the_receipt_limit_submits(): void
    {
        $this->actingAs($this->member)->post($this->storeUrl(), $this->form(['action' => 'submit']))->assertSessionHasNoErrors();

        $expense = Expense::sole();
        $this->assertSame(ExpenseStatus::Submitted, $expense->status);
        $this->assertSame($this->member->id, $expense->submitted_by);
        $this->assertSame(1, AuditEvent::where('action', 'expense.submitted')->count());
    }

    public function test_save_and_submit_above_the_limit_without_a_receipt_leaves_a_draft_and_says_why(): void
    {
        $response = $this->actingAs($this->member)->post($this->storeUrl(), $this->form(['amount' => '1000.01', 'action' => 'submit']));

        $expense = Expense::sole();
        $response->assertRedirect($this->url($expense))->assertSessionHasErrors('receipt');
        $this->assertSame(ExpenseStatus::Draft, $expense->status);
        $this->assertSame(1000_01, $expense->amount_santim);
        $this->assertSame(0, AuditEvent::where('action', 'expense.submitted')->count());

        $this->followRedirects($response)->assertOk()->assertSee('Attach a receipt: this expense is above the amount that needs one.');
    }

    public function test_save_and_submit_above_the_limit_with_a_receipt_in_the_same_form_submits(): void
    {
        $this->actingAs($this->member)
            ->post($this->storeUrl(), $this->form(['amount' => '25000', 'action' => 'submit', 'receipt' => $this->receipt()]))
            ->assertSessionHasNoErrors();

        $expense = Expense::sole();
        $this->assertSame(ExpenseStatus::Submitted, $expense->status);

        $receipt = $expense->attachments()->sole();
        $this->assertSame('expense', $receipt->attachable_type);
        $this->assertSame($this->project->id, $receipt->project_id);
        $this->assertSame($this->organization->id, $receipt->organization_id);
        $this->assertStringStartsWith("org-{$this->organization->id}/expenses/{$expense->id}/", $receipt->path);
        Storage::disk($this->disk)->assertExists($receipt->path);
    }

    public function test_a_bad_receipt_in_the_form_saves_nothing(): void
    {
        $this->actingAs($this->member)
            ->post($this->storeUrl(), $this->form(['receipt' => UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')]))
            ->assertSessionHasErrors('receipt');

        $this->assertSame(0, Expense::count());
        $this->assertSame([], Storage::disk($this->disk)->allFiles());
    }

    // ---- Editing and deleting -------------------------------------------

    public function test_the_creator_edits_a_draft_and_the_change_is_audited(): void
    {
        $expense = $this->expense();
        $editUrl = $this->org("/projects/{$this->project->id}/expenses/{$expense->id}/edit");

        $this->actingAs($this->member)->get($editUrl)->assertOk()->assertSee('500.00')->assertSee('Merkato Cement');

        $this->actingAs($this->member)
            ->put($this->url($expense), $this->form(['amount' => '620', 'vendor' => 'Abay Hardware']))
            ->assertSessionHasNoErrors()->assertRedirect($this->url($expense));

        $expense->refresh();
        $this->assertSame(620_00, $expense->amount_santim);
        $this->assertSame('Abay Hardware', $expense->vendor);
        $this->assertSame(ExpenseStatus::Draft, $expense->status);

        $event = AuditEvent::where('action', 'expense.updated')->sole();
        $this->assertSame([500_00, 620_00], $event->changes['amount_santim']);
        $this->assertSame(['Merkato Cement', 'Abay Hardware'], $event->changes['vendor']);
        $this->assertSame($this->project->id, $event->project_id);
    }

    public function test_only_the_creator_edits_or_deletes_and_a_manager_does_not(): void
    {
        $expense = $this->expense();
        $editUrl = $this->org("/projects/{$this->project->id}/expenses/{$expense->id}/edit");
        $colleague = $this->addMember($this->organization, User::factory()->create());

        foreach ([$this->owner, $this->admin, $colleague, $this->viewer] as $user) {
            $this->actingAs($user)->get($editUrl)->assertForbidden();
            $this->actingAs($user)->put($this->url($expense), $this->form(['amount' => '1']))->assertForbidden();
            $this->actingAs($user)->delete($this->url($expense))->assertForbidden();
            $this->actingAs($user)->post($this->url($expense, '/submit'))->assertForbidden();
        }

        $this->assertSame(500_00, $expense->fresh()->amount_santim);
        $this->assertSame(ExpenseStatus::Draft, $expense->fresh()->status);
    }

    public function test_nobody_edits_or_deletes_after_submission_but_a_rejected_expense_is_editable_again(): void
    {
        foreach ([ExpenseStatus::Submitted, ExpenseStatus::Approved, ExpenseStatus::Paid] as $status) {
            $expense = $this->expense(500_00, $status);

            foreach ([$this->member, $this->admin] as $user) {
                $this->actingAs($user)->get($this->org("/projects/{$this->project->id}/expenses/{$expense->id}/edit"))->assertForbidden();
                $this->actingAs($user)->put($this->url($expense), $this->form(['amount' => '1']))->assertForbidden();
                $this->actingAs($user)->delete($this->url($expense))->assertForbidden();
            }

            $this->assertSame(500_00, $expense->fresh()->amount_santim);
        }

        $rejected = $this->expense(500_00, ExpenseStatus::Rejected);

        $this->actingAs($this->member)->put($this->url($rejected), $this->form(['amount' => '480', 'action' => 'submit']))->assertSessionHasNoErrors();

        $this->assertSame(480_00, $rejected->fresh()->amount_santim);
        $this->assertSame(ExpenseStatus::Submitted, $rejected->fresh()->status);
    }

    public function test_the_edit_url_needs_the_expenses_own_project(): void
    {
        $expense = $this->expense();
        $other = Project::factory()->for($this->organization)->create();

        $this->actingAs($this->member)->get($this->org("/projects/{$other->id}/expenses/{$expense->id}/edit"))->assertNotFound();
    }

    public function test_deleting_a_draft_removes_its_receipt_files(): void
    {
        $expense = $this->expense();
        $receipt = $this->attach($expense);
        Storage::disk($this->disk)->assertExists($receipt->path);

        $this->actingAs($this->member)->delete($this->url($expense))
            ->assertRedirect($this->storeUrl());

        $this->assertModelMissing($expense);
        $this->assertModelMissing($receipt);
        Storage::disk($this->disk)->assertMissing($receipt->path);
        $this->assertSame([], Storage::disk($this->disk)->allFiles());
        $this->assertSame(1, AuditEvent::where('action', 'expense.deleted')->count());
        $this->assertSame(1, AuditEvent::where('action', 'attachment.deleted')->count());
    }

    // ---- Receipts -------------------------------------------------------

    public function test_the_creator_uploads_a_receipt_while_the_expense_is_editable(): void
    {
        $expense = $this->expense(5000_00);

        $this->actingAs($this->member)->post($this->url($expense, '/receipts'), ['file' => $this->receipt('cement invoice.pdf')])
            ->assertSessionHasNoErrors()->assertRedirect();

        $receipt = $expense->attachments()->sole();
        $this->assertSame('cement invoice.pdf', $receipt->original_name);
        $this->assertSame($this->member->id, $receipt->uploaded_by);
        $this->assertStringStartsWith("org-{$this->organization->id}/expenses/{$expense->id}/", $receipt->path);
        Storage::disk($this->disk)->assertExists($receipt->path);

        // Now it can be submitted although it is above the limit.
        $this->actingAs($this->member)->post($this->url($expense, '/submit'))->assertSessionHasNoErrors();
        $this->assertSame(ExpenseStatus::Submitted, $expense->fresh()->status);

        // Not after submission, and never by someone else.
        $this->actingAs($this->member)->post($this->url($expense, '/receipts'), ['file' => $this->receipt()])->assertForbidden();

        $draft = $this->expense();
        $this->actingAs($this->admin)->post($this->url($draft, '/receipts'), ['file' => $this->receipt()])->assertForbidden();
        $this->actingAs($this->viewer)->post($this->url($draft, '/receipts'), ['file' => $this->receipt()])->assertForbidden();

        $this->assertSame(1, Attachment::count());
    }

    public function test_a_receipt_of_the_wrong_type_is_rejected(): void
    {
        $expense = $this->expense();

        $this->actingAs($this->member)
            ->post($this->url($expense, '/receipts'), ['file' => UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->member)->post($this->url($expense, '/receipts'), [])->assertSessionHasErrors('file');

        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk($this->disk)->allFiles());
    }

    public function test_every_member_downloads_a_receipt(): void
    {
        $receipt = $this->attach($this->expense());

        foreach ([$this->viewer, $this->member, $this->admin] as $user) {
            $response = $this->actingAs($user)->get($this->org("/attachments/{$receipt->id}"))->assertOk();
            $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        }
    }

    public function test_a_receipt_is_deleted_only_by_the_creator_and_never_after_submission(): void
    {
        $expense = $this->expense();
        $receipt = $this->attach($expense);
        $deleteUrl = $this->org("/attachments/{$receipt->id}");

        // Not a manager, not a colleague, not a viewer.
        foreach ([$this->owner, $this->admin, $this->addMember($this->organization, User::factory()->create()), $this->viewer] as $user) {
            $this->actingAs($user)->delete($deleteUrl)->assertForbidden();
        }

        // Not even the creator once it is submitted, approved or paid.
        foreach ([ExpenseStatus::Submitted, ExpenseStatus::Approved, ExpenseStatus::Paid] as $status) {
            $expense->forceFill(['status' => $status])->save();
            $this->actingAs($this->member)->delete($deleteUrl)->assertForbidden();
            $this->actingAs($this->admin)->delete($deleteUrl)->assertForbidden();
        }

        $this->assertModelExists($receipt);
        Storage::disk($this->disk)->assertExists($receipt->path);

        // The creator, while it is a draft (or rejected): back to the expense page.
        $expense->forceFill(['status' => ExpenseStatus::Rejected])->save();
        $this->actingAs($this->member)->delete($deleteUrl)->assertRedirect($this->url($expense));

        $this->assertModelMissing($receipt);
        Storage::disk($this->disk)->assertMissing($receipt->path);
    }

    public function test_another_organizations_receipt_and_expense_ids_are_not_found(): void
    {
        $elsewhere = Organization::factory()->create();
        $theirProject = Project::factory()->for($elsewhere)->create();
        $theirs = Expense::factory()->for($theirProject)->submitted()->create(['vendor' => 'Secret Vendor']);
        $theirs->forceFill(['created_by' => $this->member->id])->save();
        $theirReceipt = $this->attach($theirs);

        $this->actingAs($this->admin);

        $this->get($this->org("/attachments/{$theirReceipt->id}"))->assertNotFound();
        $this->delete($this->org("/attachments/{$theirReceipt->id}"))->assertNotFound();

        $this->get($this->url($theirs))->assertNotFound();
        $this->get($this->org("/projects/{$this->project->id}/expenses/{$theirs->id}/edit"))->assertNotFound();
        $this->put($this->url($theirs), $this->form())->assertNotFound();
        $this->delete($this->url($theirs))->assertNotFound();
        $this->post($this->url($theirs, '/receipts'), ['file' => $this->receipt()])->assertNotFound();

        foreach (['submit', 'approve', 'reject', 'pay', 'corrections'] as $action) {
            $this->post($this->url($theirs, "/{$action}"), ['rejection_reason' => 'x', 'amount' => '1', 'reason' => 'x'])->assertNotFound();
        }

        // Their project under my organization's URL.
        $this->get($this->org("/projects/{$theirProject->id}/expenses"))->assertNotFound();
        $this->post($this->org("/projects/{$theirProject->id}/expenses"), $this->form())->assertNotFound();

        $this->assertSame(ExpenseStatus::Submitted, $theirs->fresh()->status);
        $this->assertModelExists($theirReceipt);
        $this->assertSame(1, Expense::count());
    }

    // ---- The expense page ----------------------------------------------

    public function test_the_page_shows_the_expense_to_every_member_with_only_the_buttons_they_may_use(): void
    {
        $task = Task::factory()->for($this->project)->create(['title' => 'Pour the slab']);
        $expense = $this->expense(750_25);
        $expense->update(['task_id' => $task->id, 'description' => 'Twenty bags']);
        $this->attach($expense);

        // The creator of a draft.
        $this->actingAs($this->member)->get($this->url($expense))->assertOk()
            ->assertSee('ETB 750.25')->assertSee('Merkato Cement')->assertSee('Draft')->assertSee('Dawit Bekele')
            ->assertSee('Pour the slab')->assertSee('Bole Office')->assertSee('receipt.pdf')->assertSee('Twenty bags')
            ->assertSee('Submit for approval')->assertSee('Edit')->assertSee('Delete this expense')
            ->assertDontSee('Approve')->assertDontSee('Add a correction');

        // A manager sees a draft but can do nothing to it; a viewer likewise.
        foreach ([$this->admin, $this->viewer] as $user) {
            $this->actingAs($user)->get($this->url($expense))->assertOk()->assertSee('ETB 750.25')
                ->assertDontSee('Submit for approval')->assertDontSee('Delete this expense')->assertDontSee('Approve')->assertDontSee('Add a receipt');
        }

        // Submitted: the manager decides, the creator waits.
        $this->actingAs($this->member)->post($this->url($expense, '/submit'))->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get($this->url($expense))->assertOk()
            ->assertSee('Waiting for approval')->assertSee('Approve')->assertSee('Reason for rejecting')->assertDontSee('Mark as paid');
        $this->actingAs($this->member)->get($this->url($expense))->assertOk()
            ->assertDontSee('Approve')->assertDontSee('Submit for approval')->assertDontSee('Delete this expense');
        $this->actingAs($this->viewer)->get($this->url($expense))->assertOk()->assertDontSee('Approve');

        // Approved: pay and correct.
        $this->actingAs($this->admin)->post($this->url($expense, '/approve'))->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get($this->url($expense))->assertOk()
            ->assertSee('Mark as paid')->assertSee('Add a correction')->assertSee('Almaz Admin')
            // The history of this expense.
            ->assertSee('Entered')->assertSee('Submitted')->assertSee('Approved by');
        $this->actingAs($this->member)->get($this->url($expense))->assertOk()->assertDontSee('Mark as paid')->assertDontSee('Add a correction');
    }

    public function test_the_page_shows_the_rejection_reason_and_the_corrections_with_the_net_amount(): void
    {
        $rejected = $this->expense(300_00, ExpenseStatus::Submitted);
        $this->actingAs($this->admin)->post($this->url($rejected, '/reject'), ['rejection_reason' => 'The invoice is for another site'])->assertSessionHasNoErrors();
        $this->actingAs($this->member)->get($this->url($rejected))->assertOk()
            ->assertSee('The invoice is for another site')->assertSee('Submit for approval');

        $approved = $this->expense(1000_00, ExpenseStatus::Approved);
        $this->actingAs($this->admin)->post($this->url($approved, '/corrections'), ['amount' => '-250.50', 'reason' => 'Two bags were returned'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post($this->url($approved, '/corrections'), ['amount' => '10', 'reason' => 'Delivery fee was left out'])->assertSessionHasNoErrors();

        $this->actingAs($this->viewer)->get($this->url($approved))->assertOk()
            ->assertSee('Two bags were returned')->assertSee('-ETB 250.50')
            ->assertSee('Delivery fee was left out')->assertSee('ETB 10.00')
            ->assertSee('ETB 759.50');

        // A correction has its own page, which points back, and cannot itself be corrected or paid.
        $correction = $approved->corrections()->oldest('id')->firstOrFail();
        $this->actingAs($this->admin)->get($this->url($correction))->assertOk()
            ->assertSee('This entry corrects')->assertDontSee('Mark as paid')->assertDontSee('Add a correction');
    }

    // ---- The workflow buttons --------------------------------------------

    public function test_a_member_or_viewer_cannot_approve_reject_pay_or_correct(): void
    {
        $submitted = $this->expense(500_00, ExpenseStatus::Submitted, $this->admin);
        $approved = $this->expense(500_00, ExpenseStatus::Approved, $this->admin);

        foreach ([$this->member, $this->viewer] as $user) {
            $this->actingAs($user)->post($this->url($submitted, '/approve'))->assertForbidden();
            $this->actingAs($user)->post($this->url($submitted, '/reject'), ['rejection_reason' => 'No'])->assertForbidden();
            $this->actingAs($user)->post($this->url($approved, '/pay'))->assertForbidden();
            $this->actingAs($user)->post($this->url($approved, '/corrections'), ['amount' => '-1', 'reason' => 'x'])->assertForbidden();
        }

        $this->actingAs($this->viewer)->post($this->url($this->expense(1_00, ExpenseStatus::Draft, $this->viewer), '/submit'))->assertForbidden();

        $this->assertSame(ExpenseStatus::Submitted, $submitted->fresh()->status);
        $this->assertSame(ExpenseStatus::Approved, $approved->fresh()->status);
        $this->assertSame(0, $approved->corrections()->count());
    }

    public function test_a_manager_approves_pays_and_rejects(): void
    {
        $expense = $this->expense(500_00, ExpenseStatus::Submitted);

        $this->actingAs($this->admin)->post($this->url($expense, '/approve'))->assertSessionHasNoErrors()->assertRedirect($this->url($expense));
        $expense->refresh();
        $this->assertSame(ExpenseStatus::Approved, $expense->status);
        $this->assertSame($this->admin->id, $expense->decided_by);

        $this->actingAs($this->owner)->post($this->url($expense, '/pay'))->assertSessionHasNoErrors();
        $this->assertSame(ExpenseStatus::Paid, $expense->fresh()->status);
        $this->assertNotNull($expense->fresh()->paid_at);

        $other = $this->expense(200_00, ExpenseStatus::Submitted);
        $this->actingAs($this->owner)->post($this->url($other, '/reject'), ['rejection_reason' => 'Wrong project'])->assertSessionHasNoErrors();
        $other->refresh();
        $this->assertSame(ExpenseStatus::Rejected, $other->status);
        $this->assertSame('Wrong project', $other->rejection_reason);

        $this->assertSame(1, AuditEvent::where('action', 'expense.approved')->count());
        $this->assertSame(1, AuditEvent::where('action', 'expense.paid')->count());
        $this->assertSame(1, AuditEvent::where('action', 'expense.rejected')->count());
    }

    public function test_a_manager_cannot_approve_their_own_expense_and_sees_why(): void
    {
        $expense = $this->expense(500_00, ExpenseStatus::Submitted, $this->admin);

        $response = $this->actingAs($this->admin)->from($this->url($expense))->post($this->url($expense, '/approve'));

        $response->assertRedirect($this->url($expense))->assertSessionHasErrors('expense');
        $this->assertSame(ExpenseStatus::Submitted, $expense->fresh()->status);
        $this->followRedirects($response)->assertOk()->assertSee('You cannot approve your own expense. Ask another admin.');

        // Another manager can.
        $this->actingAs($this->owner)->post($this->url($expense, '/approve'))->assertSessionHasNoErrors();
        $this->assertSame(ExpenseStatus::Approved, $expense->fresh()->status);
    }

    public function test_submitting_above_the_limit_without_a_receipt_is_refused_on_the_page(): void
    {
        $expense = $this->expense(1000_01);

        $response = $this->actingAs($this->member)->from($this->url($expense))->post($this->url($expense, '/submit'));

        $response->assertRedirect($this->url($expense))->assertSessionHasErrors('receipt');
        $this->assertSame(ExpenseStatus::Draft, $expense->fresh()->status);
        $this->followRedirects($response)->assertOk()->assertSee('Attach a receipt: this expense is above the amount that needs one.');

        // Exactly at the limit needs none.
        $atLimit = $this->expense(1000_00);
        $this->actingAs($this->member)->post($this->url($atLimit, '/submit'))->assertSessionHasNoErrors();
        $this->assertSame(ExpenseStatus::Submitted, $atLimit->fresh()->status);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $expense = $this->expense(500_00, ExpenseStatus::Submitted);

        foreach ([[], ['rejection_reason' => ''], ['rejection_reason' => '   '], ['rejection_reason' => str_repeat('x', 501)]] as $input) {
            $this->actingAs($this->admin)->from($this->url($expense))->post($this->url($expense, '/reject'), $input)
                ->assertRedirect($this->url($expense))->assertSessionHasErrors('rejection_reason');
        }

        $this->assertSame(ExpenseStatus::Submitted, $expense->fresh()->status);
    }

    public function test_buttons_pressed_on_a_stale_page_show_an_error_instead_of_failing(): void
    {
        $expense = $this->expense(500_00, ExpenseStatus::Submitted);
        $this->actingAs($this->admin)->post($this->url($expense, '/approve'))->assertSessionHasNoErrors();

        // The owner's page still showed "Approve" and "Reject".
        $response = $this->actingAs($this->owner)->from($this->url($expense))->post($this->url($expense, '/approve'));
        $response->assertRedirect($this->url($expense))->assertSessionHasErrors('expense');
        $this->followRedirects($response)->assertOk()->assertSee('Only an expense waiting for approval can be approved.');

        $this->actingAs($this->owner)->post($this->url($expense, '/reject'), ['rejection_reason' => 'Late'])->assertSessionHasErrors('expense');

        // The creator's page still showed "Submit".
        $this->actingAs($this->member)->post($this->url($expense, '/submit'))->assertSessionHasErrors('expense');

        // Paying a draft, correcting a draft.
        $draft = $this->expense();
        $this->actingAs($this->admin)->post($this->url($draft, '/pay'))->assertSessionHasErrors('expense');
        $this->actingAs($this->admin)->post($this->url($draft, '/corrections'), ['amount' => '-1', 'reason' => 'x'])->assertSessionHasErrors('expense');

        $this->assertSame(ExpenseStatus::Approved, $expense->fresh()->status);
        $this->assertSame($this->admin->id, $expense->fresh()->decided_by);
        $this->assertSame(ExpenseStatus::Draft, $draft->fresh()->status);
        $this->assertSame(1, AuditEvent::where('action', 'expense.approved')->count());
    }

    public function test_corrections_follow_the_rules(): void
    {
        $expense = $this->expense(1000_00, ExpenseStatus::Approved);
        $correct = fn (array $input) => $this->actingAs($this->admin)->from($this->url($expense))->post($this->url($expense, '/corrections'), $input);

        // Badly formed or incomplete.
        $correct(['amount' => 'abc', 'reason' => 'x'])->assertSessionHasErrors('amount');
        $correct(['amount' => '--5', 'reason' => 'x'])->assertSessionHasErrors('amount');
        $correct(['amount' => '1.234', 'reason' => 'x'])->assertSessionHasErrors('amount');
        $correct(['amount' => '', 'reason' => 'x'])->assertSessionHasErrors('amount');
        $correct(['amount' => '-10'])->assertSessionHasErrors('reason');
        $correct(['amount' => '0', 'reason' => 'Nothing'])->assertSessionHasErrors('amount');

        // Taking away more than the expense: refused, with the reason on the page.
        $response = $correct(['amount' => '-1000.01', 'reason' => 'Too much']);
        $response->assertRedirect($this->url($expense))->assertSessionHasErrors('amount');
        $this->followRedirects($response)->assertOk()->assertSee('A correction cannot take away more than the expense itself.');
        $this->assertSame(0, $expense->corrections()->count());

        // A valid one, exact to the santim.
        $correct(['amount' => '-400.75', 'reason' => 'Returned goods'])->assertSessionHasNoErrors();
        $correction = $expense->corrections()->sole();
        $this->assertSame(-400_75, $correction->amount_santim);
        $this->assertSame(ExpenseStatus::Approved, $correction->status);
        $this->assertSame($this->admin->id, $correction->created_by);
        $this->assertSame('Returned goods', $correction->description);

        // Earlier corrections count: 599.25 is left.
        $correct(['amount' => '-599.26', 'reason' => 'One santim too many'])->assertSessionHasErrors('amount');
        $correct(['amount' => '-599.25', 'reason' => 'All of it'])->assertSessionHasNoErrors();
        $this->assertSame(-1000_00, (int) $expense->corrections()->sum('amount_santim'));

        // A correction is not corrected itself.
        $this->actingAs($this->admin)->post($this->url($correction, '/corrections'), ['amount' => '1', 'reason' => 'x'])->assertSessionHasErrors('expense');

        $this->assertSame(1000_00, $expense->fresh()->amount_santim);
        $this->assertSame(2, AuditEvent::where('action', 'expense.corrected')->count());
    }

    // ---- On the task page, and the receipt limit setting -----------------

    public function test_the_task_page_lists_the_expenses_recorded_against_the_task(): void
    {
        $task = Task::factory()->for($this->project)->create();
        $otherTask = Task::factory()->for($this->project)->create();
        $taskUrl = $this->org("/projects/{$this->project->id}/tasks/{$task->id}");

        $this->actingAs($this->member)->get($taskUrl)->assertOk()
            ->assertSee('No expenses recorded against this task.')
            ->assertSee("/projects/{$this->project->id}/expenses/create?task={$task->id}", false);

        $this->expense(300_00, ExpenseStatus::Approved)->update(['task_id' => $task->id, 'vendor' => 'Abay Hardware']);
        $this->expense(120_50, ExpenseStatus::Paid)->update(['task_id' => $task->id]);
        $this->expense(999_00, ExpenseStatus::Submitted)->update(['task_id' => $task->id, 'vendor' => 'Pending Vendor']);
        $this->expense(777_00, ExpenseStatus::Approved)->update(['task_id' => $otherTask->id, 'vendor' => 'Other Task Vendor']);

        $this->actingAs($this->viewer)->get($taskUrl)->assertOk()
            ->assertSee('Abay Hardware')->assertSee('ETB 300.00')->assertSee('ETB 120.50')
            ->assertSee('Pending Vendor')->assertSee('ETB 999.00')
            // Spent on the task: approved and paid only.
            ->assertSee('ETB 420.50')
            ->assertDontSee('Other Task Vendor')
            ->assertDontSee('expenses/create?task=', false);
    }

    public function test_managers_set_the_amount_above_which_a_receipt_is_required_and_it_is_used(): void
    {
        $settings = ['name' => 'Entoto Builders', 'currency' => 'ETB', 'timezone' => 'Africa/Addis_Ababa'];

        $this->actingAs($this->admin)->get($this->org('/settings'))->assertOk()->assertSee('Receipts are required above')->assertSee('1000.00');

        foreach (['-1', 'abc', '10.999', ''] as $bad) {
            $this->actingAs($this->admin)->put($this->org('/settings'), $settings + ['receipt_required_above' => $bad])->assertSessionHasErrors('receipt_required_above');
        }

        $this->actingAs($this->member)->put($this->org('/settings'), $settings + ['receipt_required_above' => '1'])->assertForbidden();
        $this->assertSame(1000_00, (int) $this->organization->fresh()->receipt_required_above_santim);

        $this->actingAs($this->admin)->put($this->org('/settings'), $settings + ['receipt_required_above' => '200.50'])->assertSessionHasNoErrors();
        $this->assertSame(200_50, (int) $this->organization->fresh()->receipt_required_above_santim);

        $event = AuditEvent::where('action', 'organization.updated')->sole();
        $this->assertSame([1000_00, 200_50], array_map('intval', $event->changes['receipt_required_above_santim']));

        // 500 birr needed no receipt before; now it does.
        $this->actingAs($this->member)->post($this->storeUrl(), $this->form(['amount' => '500', 'action' => 'submit']))->assertSessionHasErrors('receipt');
        $this->assertSame(ExpenseStatus::Draft, Expense::sole()->status);

        $this->actingAs($this->member)->post($this->storeUrl(), $this->form(['amount' => '200.50', 'action' => 'submit']))->assertSessionHasNoErrors();

        // Zero: every expense needs a receipt.
        $this->actingAs($this->owner)->put($this->org('/settings'), $settings + ['receipt_required_above' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $this->organization->fresh()->receipt_required_above_santim);
    }
}
