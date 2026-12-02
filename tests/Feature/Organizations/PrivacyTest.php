<?php

namespace Tests\Feature\Organizations;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Comment;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Taking your data out, and having it erased. */
class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(['password' => 'owner-password']), Role::Owner);
        $this->member = $this->addMember($this->organization, User::factory()->create(['password' => 'member-password']));
    }

    /** @return array<string, list<list<mixed>>> sheet name => rows */
    private function workbook(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }

        $reader->close();

        return $sheets;
    }

    public function test_the_owner_downloads_everything_the_organization_entered_and_nothing_else(): void
    {
        $project = Project::factory()->for($this->organization)->create(['name' => 'Bole Office', 'budget_santim' => 500_000_00]);
        $task = Task::factory()->for($project)->create(['title' => 'Survey', 'estimated_cost_santim' => 1_234_50]);
        Comment::factory()->for($task)->create(['body' => '=SUM(A1) looks like a formula', 'user_id' => $this->member->id]);
        Expense::factory()->for($project)->approved()->create(['amount_santim' => 750_50, 'vendor' => 'Addis Cement']);

        $other = Organization::factory()->create();
        Task::factory()->for(Project::factory()->for($other)->create(['name' => 'Secret Other Project']))->create(['title' => 'Secret Other Task']);

        $response = $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}/settings/export")->assertOk();
        $this->assertStringContainsString('organization-data-', $response->headers->get('content-disposition'));

        $sheets = $this->workbook($response->getFile()->getPathname());

        $this->assertSame(['Members', 'Projects', 'Budget lines', 'Tasks', 'Expenses', 'Comments', 'Task fields', 'Risks and issues', 'Time', 'Documents', 'Files', 'Audit log'], array_keys($sheets));
        $this->assertCount(3, $sheets['Members'], 'Heading plus two members.');
        $this->assertSame(['Bole Office', 500000.0], [$sheets['Projects'][1][1], (float) $sheets['Projects'][1][6]]);
        $this->assertSame(['Survey', 1234.5], [$sheets['Tasks'][1][2], (float) $sheets['Tasks'][1][9]]);
        $this->assertSame(['Addis Cement', 'approved', 750.5], [$sheets['Expenses'][1][3], $sheets['Expenses'][1][5], (float) $sheets['Expenses'][1][8]]);
        $this->assertSame("'=SUM(A1) looks like a formula", $sheets['Comments'][1][4], 'Text that looks like a formula is made harmless.');

        $everything = json_encode($sheets);
        $this->assertStringNotContainsString('Secret Other', $everything);
        $this->assertStringNotContainsString('password', strtolower($everything));

        $this->assertSame(1, AuditEvent::where('action', 'organization.data_exported')->count());
    }

    public function test_only_the_owner_can_export_and_it_works_on_the_free_plan(): void
    {
        $url = "/orgs/{$this->organization->id}/settings/export";

        $this->actingAs($this->member)->get($url)->assertForbidden();

        $outsider = User::factory()->create();
        $this->organizationWith($outsider);
        $this->actingAs($outsider)->get($url)->assertNotFound();

        $this->onPlan($this->organization, 'free');
        $this->actingAs($this->owner)->get($url)->assertOk();
    }

    public function test_a_deleted_organization_is_erased_after_thirty_days_files_included(): void
    {
        $disk = (string) config('tracker.attachments_disk');
        Storage::fake($disk);

        $project = Project::factory()->for($this->organization)->create();
        $task = Task::factory()->for($project)->create();
        Expense::factory()->for($project)->approved()->create();
        Storage::disk($disk)->put("org-{$this->organization->id}/tasks/{$task->id}/plan.pdf", 'x');
        $task->attachments()->create([
            'organization_id' => $this->organization->id, 'project_id' => $project->id, 'disk' => $disk,
            'path' => "org-{$this->organization->id}/tasks/{$task->id}/plan.pdf", 'original_name' => 'plan.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1,
        ]);

        $kept = Organization::factory()->create();
        Project::factory()->for($kept)->create();
        Storage::disk($disk)->put("org-{$kept->id}/tasks/1/other.pdf", 'x');

        $id = $this->organization->id;
        $this->organization->delete();

        // Still inside the 30 days: nothing is erased.
        $this->travel(29)->days();
        $this->artisan('organizations:purge')->assertSuccessful();
        $this->assertSame(1, DB::table('organizations')->where('id', $id)->count());
        $this->assertTrue(Storage::disk($disk)->exists("org-{$id}/tasks/{$task->id}/plan.pdf"));

        $this->travel(2)->days();
        $this->artisan('organizations:purge')->assertSuccessful();

        foreach (['organizations' => 'id', 'projects' => 'organization_id', 'tasks' => 'organization_id', 'expenses' => 'organization_id', 'attachments' => 'organization_id', 'audit_events' => 'organization_id', 'organization_user' => 'organization_id', 'subscriptions' => 'organization_id', 'budget_categories' => 'organization_id'] as $table => $column) {
            $this->assertSame(0, DB::table($table)->where($column, $id)->count(), "{$table} still holds rows of the erased organization");
        }
        $this->assertSame([], Storage::disk($disk)->allFiles("org-{$id}"));

        // The people keep their accounts; other organizations are untouched.
        $this->assertModelExists($this->owner);
        $this->assertSame(1, DB::table('projects')->where('organization_id', $kept->id)->count());
        $this->assertTrue(Storage::disk($disk)->exists("org-{$kept->id}/tasks/1/other.pdf"));
        $this->assertGreaterThan(0, DB::table('audit_events')->where('organization_id', $kept->id)->count());
    }

    public function test_a_user_can_delete_their_account_and_their_work_stays_without_their_name(): void
    {
        $project = Project::factory()->for($this->organization)->create();
        $task = Task::factory()->for($project)->create(['assignee_id' => $this->member->id]);
        $comment = Comment::factory()->for($task)->create(['user_id' => $this->member->id]);
        $this->actingAs($this->member);

        $this->delete('/profile', ['password' => 'wrong'])->assertSessionHasErrorsIn('deleteAccount', 'password');
        $this->assertModelExists($this->member);

        $this->delete('/profile', ['password' => 'member-password'])->assertRedirect('/login');

        $this->assertGuest();
        $this->assertModelMissing($this->member);
        $this->assertSame(1, $this->organization->users()->count());
        $this->assertNull($task->fresh()->assignee_id);
        $this->assertNull($comment->fresh()->user_id);
        $this->assertModelExists($comment);
        $this->assertSame(1, AuditEvent::where('organization_id', $this->organization->id)->where('action', 'member.account_deleted')->count());

        $this->post('/login', ['email' => $this->member->email, 'password' => 'member-password'])->assertSessionHasErrors();
    }

    public function test_an_owner_must_hand_over_or_delete_their_organization_first(): void
    {
        $this->actingAs($this->owner)->delete('/profile', ['password' => 'owner-password'])
            ->assertSessionHasErrorsIn('deleteAccount', 'password');

        $this->assertModelExists($this->owner);
        $this->assertSame(Role::Owner, $this->owner->roleIn($this->organization));
    }

    public function test_the_export_and_the_purge_run_without_the_test_bypass(): void
    {
        // As in production: only the tenant the code itself sets.
        Project::factory()->for($this->organization)->create(['name' => 'Bole Office']);
        $this->organization->delete();
        $this->travel(31)->days();

        Tenant::clear();
        $this->artisan('organizations:purge')->assertSuccessful();
        Tenant::enableBypass();

        $this->assertSame(0, DB::table('projects')->where('name', 'Bole Office')->count());
    }
}
