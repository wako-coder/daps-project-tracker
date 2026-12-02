<?php

namespace Tests\Feature\Expenses;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The expense lists: filters, totals, the CSV export and the approval queue. */
class ExpenseListsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $admin;

    private User $member;

    private User $viewer;

    private Project $bole;

    private Project $kality;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('tracker.attachments_disk'));

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->admin = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Admin']), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Dawit Bekele']), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->bole = Project::factory()->for($this->organization)->create(['name' => 'Bole Office']);
        $this->kality = Project::factory()->for($this->organization)->create(['name' => 'Kality Warehouse']);
    }

    private function listUrl(string $query = ''): string
    {
        return "/orgs/{$this->organization->id}/expenses".($query === '' ? '' : "?{$query}");
    }

    private function category(string $name): BudgetCategory
    {
        return $this->organization->budgetCategories()->where('name', $name)->sole();
    }

    private function expense(string $vendor, int $santim, ExpenseStatus $status = ExpenseStatus::Draft, array $attributes = [], ?Project $project = null, ?User $by = null): Expense
    {
        $by ??= $this->member;
        $expense = Expense::factory()->for($project ?? $this->bole)->status($status)->create(['vendor' => $vendor, 'amount_santim' => $santim] + $attributes);
        $expense->forceFill(['created_by' => $by->id] + ($status === ExpenseStatus::Draft ? [] : ['submitted_by' => $by->id, 'submitted_at' => now()]))->save();

        return $expense;
    }

    /** One of each kind, for the filter tests. */
    private function sample(): void
    {
        $this->expense('Draft Vendor', 100_10, ExpenseStatus::Draft, ['spent_on' => '2026-10-01']);
        $this->expense('Waiting Vendor', 200_20, ExpenseStatus::Submitted, ['spent_on' => '2026-10-10', 'budget_category_id' => $this->category('Labour')->id]);
        $this->expense('Approved Vendor', 300_30, ExpenseStatus::Approved, ['spent_on' => '2026-10-20'], $this->kality);
        $this->expense('Paid Vendor', 400_40, ExpenseStatus::Paid, ['spent_on' => '2026-11-05'], $this->kality, $this->admin);
        $this->expense('Rejected Vendor', 500_50, ExpenseStatus::Rejected, ['spent_on' => '2026-11-15']);
    }

    /** @param  list<string>  $seen */
    private function assertLists(string $query, array $seen, ?User $as = null): void
    {
        $all = ['Draft Vendor', 'Waiting Vendor', 'Approved Vendor', 'Paid Vendor', 'Rejected Vendor'];
        $response = $this->actingAs($as ?? $this->viewer)->get($this->listUrl($query))->assertOk();

        foreach ($all as $vendor) {
            in_array($vendor, $seen, true) ? $response->assertSee($vendor) : $response->assertDontSee($vendor);
        }
    }

    public function test_every_member_sees_all_expenses_newest_first_with_totals(): void
    {
        $this->sample();

        foreach ([$this->viewer, $this->member, $this->admin] as $user) {
            $this->actingAs($user)->get($this->listUrl())->assertOk()
                ->assertSeeInOrder(['Rejected Vendor', 'Paid Vendor', 'Approved Vendor', 'Waiting Vendor', 'Draft Vendor'])
                ->assertSee('Bole Office')->assertSee('Kality Warehouse')->assertSee('Dawit Bekele')
                // Everything: 100.10 + 200.20 + 300.30 + 400.40 + 500.50. Spent: 300.30 + 400.40.
                ->assertSee('ETB 1,501.50')
                ->assertSee('ETB 700.70')
                ->assertSee('Waiting for approval (1)');
        }
    }

    public function test_an_empty_list_says_so(): void
    {
        $this->actingAs($this->viewer)->get($this->listUrl())->assertOk()->assertSee('No expenses entered yet.');
        $this->actingAs($this->viewer)->get($this->listUrl('status=paid'))->assertOk()->assertSee('No expenses match this filter.');
        $this->actingAs($this->admin)->get($this->listUrl('status=submitted'))->assertOk()->assertSee('Nothing is waiting for approval.');
    }

    public function test_each_filter_narrows_the_list(): void
    {
        $this->sample();

        $this->assertLists('status=approved', ['Approved Vendor']);
        $this->assertLists('status=rejected', ['Rejected Vendor']);
        $this->assertLists("project={$this->kality->id}", ['Approved Vendor', 'Paid Vendor']);
        $this->assertLists('category='.$this->category('Labour')->id, ['Waiting Vendor']);
        $this->assertLists('from=2026-10-10', ['Waiting Vendor', 'Approved Vendor', 'Paid Vendor', 'Rejected Vendor']);
        $this->assertLists('to=2026-10-10', ['Draft Vendor', 'Waiting Vendor']);
        $this->assertLists('from=2026-10-10&to=2026-11-05', ['Waiting Vendor', 'Approved Vendor', 'Paid Vendor']);
        $this->assertLists('mine=1', ['Paid Vendor'], $this->admin);
        $this->assertLists('mine=1', [], $this->viewer);
        $this->assertLists("project={$this->kality->id}&status=paid&mine=1", ['Paid Vendor'], $this->admin);

        // The totals follow the filter.
        $this->actingAs($this->viewer)->get($this->listUrl("project={$this->kality->id}"))->assertSee('ETB 700.70');
        $this->actingAs($this->viewer)->get($this->listUrl('to=2026-10-10'))->assertSee('ETB 300.30')->assertSee('ETB 0.00');
    }

    public function test_unknown_filter_values_are_ignored(): void
    {
        $this->sample();
        $all = ['Draft Vendor', 'Waiting Vendor', 'Approved Vendor', 'Paid Vendor', 'Rejected Vendor'];

        $foreign = Project::factory()->for(Organization::factory()->create())->create();

        foreach (['status=nonsense', 'status[]=paid', 'project=abc', "project={$foreign->id}", 'project=99999999999999999999', 'category=0', 'category[]=1', 'from=yesterday', 'from=2026-02-31', 'to=31/12/2026', 'mine=yes', 'page=abc'] as $query) {
            $this->assertLists($query, $all);
        }
    }

    public function test_totals_cover_the_whole_filter_not_only_the_page(): void
    {
        // 30 approved expenses of 10.01 and one paid of 0.07: two pages.
        for ($i = 1; $i <= 30; $i++) {
            $this->expense("Vendor {$i}", 10_01, ExpenseStatus::Approved);
        }
        $this->expense('Small Vendor', 7, ExpenseStatus::Paid);
        // Not spent, in the same filter.
        $this->expense('Draft Vendor', 5_00);
        // A correction is a row of its own and counts in both totals.
        $corrected = Expense::where('vendor', 'Vendor 1')->sole();
        ExpenseWorkflow::correct($corrected, $this->admin, -3_03, 'Counted twice');

        // Total: 300.30 + 0.07 + 5.00 - 3.03 = 302.34. Spent: 297.34.
        foreach (['', 'page=2'] as $query) {
            $this->actingAs($this->viewer)->get($this->listUrl($query))->assertOk()
                ->assertSee('ETB 302.34')
                ->assertSee('ETB 297.34')
                ->assertSee('(entries: 33)');
        }

        $this->actingAs($this->viewer)->get($this->listUrl())->assertSee('Page 1 of 2')->assertSee('Correction of #'.$corrected->id)->assertSee('-ETB 3.03');
        $this->assertSame(25, substr_count($this->actingAs($this->viewer)->get($this->listUrl())->getContent(), '<tr id="expense-'));
        $this->assertSame(8, substr_count($this->actingAs($this->viewer)->get($this->listUrl('page=2'))->getContent(), '<tr id="expense-'));

        // The filter is kept in the page links.
        $this->actingAs($this->viewer)->get($this->listUrl('status=approved'))->assertSee('status=approved&amp;page=2', false)->assertSee('ETB 297.27');
    }

    public function test_the_csv_export_has_the_filtered_rows_and_neutralises_formulas(): void
    {
        $this->sample();
        $this->expense('=HYPERLINK("http://evil.example","Click")', 12_34, ExpenseStatus::Approved, [
            'spent_on' => '2026-11-20', 'reference_no' => '+251911', 'description' => '@SUM(A1:A9)',
        ], $this->kality);
        $this->expense('-Dash Vendor', 1_00, ExpenseStatus::Approved, ['spent_on' => '2026-11-21'], $this->kality);
        $original = Expense::where('vendor', 'Approved Vendor')->sole();
        // A correction is dated the day it is made.
        ExpenseWorkflow::correct($original, $this->admin, -50_25, 'Returned goods');

        $response = $this->actingAs($this->viewer)->get($this->listUrl("project={$this->kality->id}&status=approved&export=csv"))->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));

        // The file is written while the response is sent, when the request's tenant is no longer set.
        Tenant::clear();
        $rows = array_map('str_getcsv', array_filter(explode("\n", $response->streamedContent())));
        Tenant::enableBypass();

        $this->assertSame(['Date', 'Project', 'Category', 'Vendor', 'Reference', 'Description', 'Entered by', 'Status', 'Correction of', 'Amount'], $rows[0]);
        $this->assertCount(5, $rows);

        // Newest first.
        $this->assertSame([today()->toDateString(), 'Kality Warehouse', 'Other', 'Approved Vendor', '', 'Returned goods', 'Almaz Admin', 'approved', '#'.$original->id, '-50.25'], $rows[1]);
        $this->assertSame("'-Dash Vendor", $rows[2][3]);
        $this->assertSame('\'=HYPERLINK("http://evil.example","Click")', $rows[3][3]);
        $this->assertSame("'+251911", $rows[3][4]);
        $this->assertSame("'@SUM(A1:A9)", $rows[3][5]);
        $this->assertSame('12.34', $rows[3][9]);
        $this->assertSame(['2026-10-20', 'Kality Warehouse', 'Other', 'Approved Vendor', '', '', 'Dawit Bekele', 'approved', '', '300.30'], $rows[4]);
    }

    public function test_the_project_list_shows_only_that_project_and_writers_get_an_add_button(): void
    {
        $this->sample();
        $url = "/orgs/{$this->organization->id}/projects/{$this->kality->id}/expenses";

        $this->actingAs($this->member)->get($url)->assertOk()
            ->assertSee('Approved Vendor')->assertSee('Paid Vendor')
            ->assertDontSee('Draft Vendor')->assertDontSee('Waiting Vendor')->assertDontSee('Rejected Vendor')
            ->assertSee('ETB 700.70')
            ->assertSee('Waiting for approval (0)')
            ->assertSee('Add expense')
            ->assertSee("/projects/{$this->kality->id}/expenses/create", false);

        $this->actingAs($this->viewer)->get($url)->assertOk()->assertSee('Approved Vendor')->assertDontSee('Add expense');

        // Filters work here too, and another project's id cannot widen the list.
        $this->actingAs($this->viewer)->get("{$url}?status=paid&project={$this->bole->id}")->assertOk()
            ->assertSee('Paid Vendor')->assertDontSee('Approved Vendor')->assertDontSee('Rejected Vendor');

        $rows = array_filter(explode("\n", $this->actingAs($this->viewer)->get("{$url}?export=csv")->streamedContent()));
        $this->assertCount(3, $rows);
    }

    public function test_the_approval_queue_is_oldest_first_and_managers_decide_in_the_row(): void
    {
        $newer = $this->expense('Newer Vendor', 200_00, ExpenseStatus::Submitted, ['spent_on' => '2026-10-01']);
        $older = $this->expense('Older Vendor', 300_00, ExpenseStatus::Submitted, ['spent_on' => '2026-11-01']);
        $older->forceFill(['submitted_at' => now()->subDays(3)])->save();
        $this->expense('Draft Vendor', 100_00);

        $receipt = $older->attachments()->create([
            'organization_id' => $this->organization->id, 'project_id' => $this->bole->id, 'uploaded_by' => $this->member->id,
            'disk' => config('tracker.attachments_disk'), 'path' => 'org-x/receipt.pdf', 'original_name' => 'older-receipt.pdf', 'mime' => 'application/pdf', 'size_bytes' => 5,
        ]);

        $queueUrl = $this->listUrl('status=submitted');

        $this->actingAs($this->admin)->get($queueUrl)->assertOk()
            ->assertSee('Waiting for approval (2)')
            ->assertSeeInOrder(['Older Vendor', 'Newer Vendor'])
            ->assertDontSee('Draft Vendor')
            ->assertSee('ETB 500.00')
            ->assertSee("/expenses/{$older->id}/approve", false)
            ->assertSee("/expenses/{$older->id}/reject", false)
            ->assertSee('older-receipt.pdf')
            ->assertSee("/attachments/{$receipt->id}", false)
            ->assertSee('No receipt');

        // Members and viewers see the queue but no buttons.
        foreach ([$this->member, $this->viewer] as $user) {
            $this->actingAs($user)->get($queueUrl)->assertOk()->assertSee('Older Vendor')->assertDontSee('/approve', false)->assertDontSee('/reject', false);
        }

        // Approve from the row: back to the queue.
        $this->actingAs($this->admin)->from($queueUrl)->post("/orgs/{$this->organization->id}/expenses/{$older->id}/approve")
            ->assertRedirect($queueUrl)->assertSessionHasNoErrors();
        $this->assertSame(ExpenseStatus::Approved, $older->fresh()->status);

        // Reject without a reason: back to the queue with the message in that row.
        $response = $this->actingAs($this->admin)->from($queueUrl)->post("/orgs/{$this->organization->id}/expenses/{$newer->id}/reject", ['rejection_reason' => '']);
        $response->assertRedirect($queueUrl)->assertSessionHasErrors('rejection_reason');
        $this->followRedirects($response)->assertOk()->assertSee('Say why the expense is rejected.')->assertSee('Waiting for approval (1)');

        $this->actingAs($this->admin)->from($queueUrl)->post("/orgs/{$this->organization->id}/expenses/{$newer->id}/reject", ['rejection_reason' => 'Duplicate'])
            ->assertRedirect($queueUrl)->assertSessionHasNoErrors();
        $this->assertSame(ExpenseStatus::Rejected, $newer->fresh()->status);

        $this->actingAs($this->admin)->get($queueUrl)->assertOk()->assertSee('Nothing is waiting for approval.')->assertSee('Waiting for approval (0)');
    }

    public function test_expenses_of_another_organization_are_never_listed_or_counted(): void
    {
        $this->expense('Our Vendor', 100_00, ExpenseStatus::Approved);

        $elsewhere = Organization::factory()->create();
        $outsider = $this->addMember($elsewhere, User::factory()->create(), Role::Admin);
        $theirProject = Project::factory()->for($elsewhere)->create(['name' => 'Their Project']);
        $theirs = Expense::factory()->for($theirProject)->submitted()->create(['vendor' => 'Their Vendor', 'amount_santim' => 999_99]);

        foreach (['', 'status=submitted', "project={$theirProject->id}", "category={$theirs->budget_category_id}"] as $query) {
            $this->actingAs($this->admin)->get($this->listUrl($query))->assertOk()
                ->assertDontSee('Their Vendor')->assertDontSee('Their Project')->assertDontSee('999.99')
                ->assertSee('Waiting for approval (0)');
        }

        $this->actingAs($this->admin)->get($this->listUrl())->assertSee('ETB 100.00');

        $csv = $this->actingAs($this->admin)->get($this->listUrl('export=csv'))->streamedContent();
        $this->assertStringContainsString('Our Vendor', $csv);
        $this->assertStringNotContainsString('Their Vendor', $csv);

        // And an outsider gets nothing at all.
        $this->actingAs($outsider)->get($this->listUrl())->assertNotFound();
        $this->actingAs($outsider)->get("/orgs/{$this->organization->id}/projects/{$this->bole->id}/expenses")->assertNotFound();
    }
}
