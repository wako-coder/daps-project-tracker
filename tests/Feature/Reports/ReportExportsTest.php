<?php

namespace Tests\Feature\Reports;

use App\Jobs\BuildReportExport;
use App\Models\ReportExport;
use App\Models\User;
use App\Support\Notifications\Notifier;
use App\Support\Tenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\PreparesReportData;
use Tests\TestCase;

/** The expense ledger's files, built in the background. See PreparesReportData for the data. */
class ReportExportsTest extends TestCase
{
    use PreparesReportData, RefreshDatabase;

    private const MARCH = ['from' => '2026-03-01', 'to' => '2026-03-31'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['tracker.attachments_disk' => 'local']);

        $this->prepareReportData();
    }

    private function ask(User $user, array $input): ReportExport
    {
        $this->actingAs($user)->post(route('reports.exports.store', $this->organization), $input)
            ->assertRedirect(route('reports.index', $this->organization).'#exports')
            ->assertSessionHas('status');

        return $this->organization->reportExports()->latest('id')->firstOrFail();
    }

    /** @return list<list<string>> */
    private function csvRows(ReportExport $export): array
    {
        $content = Storage::disk($export->disk)->get($export->path);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content, 'The CSV file should start with a byte order mark so Excel reads Amharic');

        $lines = explode("\n", trim(substr($content, 3)));

        return array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), $lines);
    }

    public function test_asking_for_a_csv_ledger_builds_the_file_and_tells_the_requester(): void
    {
        $export = $this->ask($this->member, ['format' => 'csv'] + self::MARCH);

        // The queue is "sync" in tests, so the job has already run.
        $this->assertSame('done', $export->status);
        $this->assertSame($this->member->id, $export->user_id);
        $this->assertSame($this->organization->id, $export->organization_id);
        $this->assertSame('ledger', $export->type);
        $this->assertEquals(['from' => '2026-03-01', 'to' => '2026-03-31', 'project_id' => null, 'category_id' => null, 'status' => null], $export->params);
        $this->assertSame('local', $export->disk);
        $this->assertMatchesRegularExpression("#^org-{$this->organization->id}/exports/[0-9a-f-]{36}\.csv$#", $export->path);
        Storage::disk('local')->assertExists($export->path);
        $this->assertTrue($export->expires_at->equalTo(now()->addHours(24)));

        $rows = $this->csvRows($export);

        $this->assertSame(['Date', 'Project', 'Category', 'Vendor', 'Reference', 'Description', 'Entered by', 'Approved by', 'Status', 'Amount'], $rows[0]);
        $this->assertCount(1 + 7 + 2, $rows);

        // Oldest first. The vendor that looks like a formula is neutralised; the amount is a plain number with two decimals.
        $this->assertSame(['2026-03-05', 'Bole Office', 'Labour', '\'=HYPERLINK("http://evil.example")', 'INV-1', 'Site labour', 'Marta Member', 'Abebe Owner', 'Approved', '120000.00'], $rows[1]);
        $this->assertSame(['2026-03-08', 'Arada Shop', 'Other', 'Arada Vendor', '', '', 'Marta Member', 'Abebe Owner', 'Approved', '150000.00'], $rows[2]);
        $this->assertSame('ደረጃ ሲሚንቶ', $rows[3][3]);
        $this->assertSame('80500.25', $rows[3][9]);
        $this->assertSame(['Waiting for approval', '10000.00'], [$rows[4][8], $rows[4][9]]);
        // A rejected expense was decided on, but nobody approved it.
        $this->assertSame(['', 'Rejected', '7000.00'], array_slice($rows[5], 7));
        $this->assertSame(['Draft', '3000.00'], array_slice($rows[6], 8));
        // The correction: a negative number, not text made "safe" with an apostrophe.
        $this->assertSame('-20000.00', $rows[7][9]);
        $this->assertStringContainsString('Invoice overstated', $rows[7][5]);
        $this->assertSame(['Total of all rows', '350500.25'], [$rows[8][0], $rows[8][9]]);
        $this->assertSame(['Total spent (approved and paid)', '330500.25'], [$rows[9][0], $rows[9][9]]);

        $this->assertStringNotContainsString('Secret Rival', Storage::disk('local')->get($export->path));

        // The requester is told, in the app.
        $notification = $this->member->notifications()->where('data->event', 'report_ready')->sole();
        $this->assertSame($export->id, $notification->data['report_export_id']);
        $this->assertSame("/orgs/{$this->organization->id}/reports", $notification->data['url']);
        $this->assertSame('Your report export is ready to download', Notifier::text($notification->data));
        $this->assertSame(0, $this->owner->notifications()->where('data->event', 'report_ready')->count());
        $this->assertArrayHasKey('report_ready', Notifier::eventLabels());
    }

    public function test_an_excel_ledger_has_numeric_amounts_and_respects_the_filters(): void
    {
        $export = $this->ask($this->viewer, ['format' => 'xlsx', 'project_id' => $this->project->id, 'status' => 'approved'] + self::MARCH);

        $this->assertSame('done', $export->status);
        $this->assertStringEndsWith('.xlsx', $export->path);
        $this->assertSame($this->project->id, $export->params['project_id']);

        $rows = $this->readXlsx(Storage::disk('local')->path($export->path))['Expense ledger'];

        // The approved expense and its correction, then the two totals.
        $this->assertCount(1 + 2 + 2, $rows);
        $this->assertSame('\'=HYPERLINK("http://evil.example")', $rows[1][3]);
        $this->assertIsNotString($rows[1][9]);
        $this->assertEquals(120000, $rows[1][9]);
        $this->assertEquals(-20000, $rows[2][9]);
        $this->assertIsNotString($rows[2][9]);
        $this->assertEquals(['Total of all rows', 100000], [$rows[3][0], $rows[3][9]]);
        $this->assertEquals(['Total spent (approved and paid)', 100000], [$rows[4][0], $rows[4][9]]);
    }

    public function test_the_file_is_written_in_the_requesters_language(): void
    {
        $this->member->forceFill(['locale' => 'am'])->save();

        $export = $this->ask($this->member, ['format' => 'csv', 'status' => 'paid'] + self::MARCH);
        $rows = $this->csvRows($export);

        $this->assertSame('ቀን', $rows[0][0]);
        $this->assertSame('ደረጃ ሲሚንቶ', $rows[1][3]);
    }

    public function test_the_view_button_of_the_form_leads_to_the_ledger_on_screen(): void
    {
        $this->actingAs($this->viewer)->post(route('reports.exports.store', $this->organization), ['format' => 'screen', 'status' => 'paid'] + self::MARCH)
            ->assertRedirect($this->reportUrl('ledger', self::MARCH + ['status' => 'paid']));

        $this->assertSame(0, $this->organization->reportExports()->count());
    }

    public function test_an_export_needs_valid_parameters_of_this_organization(): void
    {
        Queue::fake();
        $this->actingAs($this->owner);
        $url = route('reports.exports.store', $this->organization);

        $this->post($url, self::MARCH)->assertSessionHasErrors('format');
        $this->post($url, ['format' => 'pdf'] + self::MARCH)->assertSessionHasErrors('format');
        $this->post($url, ['format' => 'csv'])->assertSessionHasErrors(['from', 'to']);
        $this->post($url, ['format' => 'csv', 'from' => '2025-01-01', 'to' => '2026-03-31'])->assertSessionHasErrors('to');
        $this->post($url, ['format' => 'csv', 'project_id' => $this->rivalProject->id] + self::MARCH)->assertSessionHasErrors('project_id');
        $this->post($url, ['format' => 'csv', 'category_id' => $this->category('Secret Rival Category', $this->rival)->id] + self::MARCH)->assertSessionHasErrors('category_id');
        $this->post($url, ['format' => 'csv', 'status' => 'everything'] + self::MARCH)->assertSessionHasErrors('status');

        // Smuggled ownership fields are ignored.
        $this->post($url, ['format' => 'csv', 'organization_id' => $this->rival->id, 'user_id' => $this->rivalAdmin->id] + self::MARCH)->assertSessionHasNoErrors();

        $export = $this->organization->reportExports()->sole();
        $this->assertSame($this->owner->id, $export->user_id);
        $this->assertSame('queued', $export->status);
        $this->assertSame(0, $this->rival->reportExports()->count());

        // The job is given ids, not a model.
        Queue::assertPushed(BuildReportExport::class, fn (BuildReportExport $job) => $job->organizationId === $this->organization->id && $job->exportId === $export->id);
    }

    public function test_only_the_requester_can_download_and_only_until_it_expires(): void
    {
        $export = $this->ask($this->member, ['format' => 'csv'] + self::MARCH);
        $url = route('reports.exports.download', [$this->organization, $export]);

        $response = $this->actingAs($this->member)->get($url);
        $response->assertOk()->assertDownload('expense-ledger-2026-03-01-to-2026-03-31.csv');
        $this->assertStringContainsString('Arada Vendor', $response->streamedContent());

        // Anyone else, even the owner, gets 404; so does someone from another organization.
        $this->actingAs($this->owner)->get($url)->assertNotFound();
        $this->actingAs($this->viewer)->get($url)->assertNotFound();
        $this->actingAs($this->rivalAdmin)->get($url)->assertNotFound();
        // The id does not resolve under another organization's address either.
        $this->actingAs($this->rivalAdmin)->get(route('reports.exports.download', [$this->rival, $export]))->assertNotFound();

        $this->travel(23)->hours();
        $this->actingAs($this->member)->get($url)->assertOk();

        $this->travel(2)->hours();
        $this->actingAs($this->member)->get($url)->assertNotFound();
    }

    public function test_an_export_that_is_not_done_or_has_lost_its_file_cannot_be_downloaded(): void
    {
        Queue::fake();
        $queued = $this->ask($this->member, ['format' => 'csv'] + self::MARCH);

        $this->actingAs($this->member)->get(route('reports.exports.download', [$this->organization, $queued]))->assertNotFound();

        $queued->update(['status' => 'done', 'disk' => 'local', 'path' => "org-{$this->organization->id}/exports/gone.csv", 'expires_at' => now()->addHour()]);

        $this->get(route('reports.exports.download', [$this->organization, $queued]))->assertNotFound();
    }

    public function test_a_build_that_fails_marks_the_export_failed_without_an_error_page(): void
    {
        // There is no such disk, so writing the file throws.
        config(['tracker.attachments_disk' => 'no-such-disk']);

        $export = $this->ask($this->member, ['format' => 'csv'] + self::MARCH);

        $this->assertSame('failed', $export->status);
        $this->assertSame('InvalidArgumentException', $export->error);
        $this->assertNull($export->path);
        $this->assertNull($export->expires_at);
        $this->assertSame(0, $this->member->notifications()->count());

        $this->actingAs($this->member)->get(route('reports.exports.download', [$this->organization, $export]))->assertNotFound();
        $this->get(route('reports.index', $this->organization))
            ->assertOk()->assertSee('Failed')->assertSee('The file could not be made. Please try again.')->assertDontSee('InvalidArgumentException');
    }

    public function test_the_job_sets_the_tenant_itself(): void
    {
        $export = $this->organization->reportExports()->create([
            'user_id' => $this->member->id, 'type' => 'ledger', 'format' => 'csv', 'status' => 'queued',
            'params' => ['from' => '2026-03-01', 'to' => '2026-03-31', 'project_id' => null, 'category_id' => null, 'status' => null],
        ]);

        // As in a queue worker: no tenant, so no tenant rows are visible.
        Tenant::clear();
        $this->assertNull(ReportExport::find($export->id));

        (new BuildReportExport($this->organization->id, $export->id))->handle();

        // The job put the context back as it found it.
        $this->assertNull(Tenant::id());
        $this->assertFalse(Tenant::bypassing());

        Tenant::enableBypass();
        $export->refresh();

        $this->assertSame('done', $export->status);
        Storage::disk('local')->assertExists($export->path);

        $rows = $this->csvRows($export);
        $this->assertCount(1 + 7 + 2, $rows);
        $this->assertSame('350500.25', $rows[8][9]);
        $this->assertStringNotContainsString('Secret Rival', Storage::disk('local')->get($export->path));
        $this->assertSame(1, $this->member->notifications()->where('data->event', 'report_ready')->count());
    }

    public function test_the_job_does_nothing_for_an_export_of_another_organization_or_one_already_built(): void
    {
        $export = $this->ask($this->member, ['format' => 'csv'] + self::MARCH);
        $path = $export->path;

        // Run again: already done, so nothing changes and nobody is told twice.
        (new BuildReportExport($this->organization->id, $export->id))->handle();
        // The wrong organization for this export.
        (new BuildReportExport($this->rival->id, $export->id))->handle();

        $this->assertSame($path, $export->fresh()->path);
        $this->assertSame(1, $this->member->notifications()->count());
        $this->assertSame([], Storage::disk('local')->allFiles("org-{$this->rival->id}"));
    }

    public function test_the_reports_page_lists_only_my_own_last_ten_exports(): void
    {
        Queue::fake();

        $mine = $this->ask($this->member, ['format' => 'csv'] + self::MARCH);
        $this->ask($this->owner, ['format' => 'xlsx', 'from' => '2025-12-01', 'to' => '2025-12-31']);

        $this->actingAs($this->member)->get(route('reports.index', $this->organization))
            ->assertOk()->assertSee('Queued')->assertSee('2026-03-01 – 2026-03-31')->assertDontSee('2025-12-01 – 2025-12-31')->assertDontSee('Download</a>', false);

        $mine->update(['status' => 'done', 'disk' => 'local', 'path' => 'org-1/exports/x.csv', 'expires_at' => now()->addDay()]);

        $this->get(route('reports.index', $this->organization))
            ->assertOk()->assertSee('Ready')->assertSee(route('reports.exports.download', [$this->organization, $mine]));

        $this->travel(25)->hours();

        $this->get(route('reports.index', $this->organization))
            ->assertOk()->assertSee('Expired')->assertDontSee(route('reports.exports.download', [$this->organization, $mine]));

        for ($i = 1; $i <= 11; $i++) {
            $this->ask($this->member, ['format' => 'csv', 'from' => sprintf('2024-01-%02d', $i), 'to' => '2024-02-01']);
        }

        $this->get(route('reports.index', $this->organization))
            ->assertOk()->assertSee('2024-01-11 – 2024-02-01')->assertSee('2024-01-02 – 2024-02-01')->assertDontSee('2024-01-01 – 2024-02-01')->assertDontSee('2026-03-01 – 2026-03-31');
    }

    public function test_the_prune_command_deletes_expired_exports_and_fails_stuck_ones(): void
    {
        $expired = $this->ask($this->member, ['format' => 'csv'] + self::MARCH);
        $rivalExport = $this->rival->reportExports()->create(['user_id' => $this->rivalAdmin->id, 'type' => 'ledger', 'format' => 'csv', 'status' => 'done', 'disk' => 'local', 'path' => "org-{$this->rival->id}/exports/old.csv", 'expires_at' => now()->addHours(24)]);
        Storage::disk('local')->put($rivalExport->path, 'x');

        $this->travel(25)->hours();

        $fresh = $this->ask($this->member, ['format' => 'xlsx'] + self::MARCH);

        $stuckQueued = $this->organization->reportExports()->create(['user_id' => $this->member->id, 'type' => 'ledger', 'format' => 'csv', 'status' => 'queued']);
        $stuckRunning = $this->organization->reportExports()->create(['user_id' => $this->member->id, 'type' => 'ledger', 'format' => 'csv', 'status' => 'running']);
        $waiting = $this->organization->reportExports()->create(['user_id' => $this->member->id, 'type' => 'ledger', 'format' => 'csv', 'status' => 'queued']);
        ReportExport::whereKey([$stuckQueued->id, $stuckRunning->id])->update(['created_at' => now()->subHours(25)]);
        ReportExport::whereKey($waiting->id)->update(['created_at' => now()->subHours(23)]);

        // As the scheduler runs it: with no tenant set.
        Tenant::clear();
        $this->artisan('reports:prune-exports')->assertSuccessful();
        Tenant::enableBypass();

        $this->assertModelMissing($expired);
        Storage::disk('local')->assertMissing($expired->path);
        $this->assertModelMissing($rivalExport);
        Storage::disk('local')->assertMissing($rivalExport->path);

        $this->assertSame('done', $fresh->fresh()->status);
        Storage::disk('local')->assertExists($fresh->path);

        $this->assertSame('failed', $stuckQueued->fresh()->status);
        $this->assertSame('failed', $stuckRunning->fresh()->status);
        $this->assertSame('queued', $waiting->fresh()->status);
    }

    public function test_the_prune_command_is_scheduled_hourly(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'reports:prune-exports'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }
}
