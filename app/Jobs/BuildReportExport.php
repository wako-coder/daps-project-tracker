<?php

namespace App\Jobs;

use App\Models\Organization;
use App\Models\ReportExport;
use App\Reports\ExpenseLedger;
use App\Support\Notifications\Notifier;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds a report file in the background and tells the person who asked for it.
 *
 * A job runs outside any request, where no tenant is set and the database
 * shows no tenant rows. So the job carries ids, not a model (a serialized
 * model would be looked up again with no tenant and not be found), and does
 * all its work inside Tenant::run() for its organization.
 */
class BuildReportExport implements ShouldQueue
{
    use Queueable;

    /** A half-written file is not worth retrying blindly: the person can ask again. */
    public int $tries = 1;

    /** Kept below the queue's retry_after (90 seconds), so a slow build is never started a second time. */
    public int $timeout = 80;

    public function __construct(public readonly int $organizationId, public readonly int $exportId) {}

    public function handle(): void
    {
        Tenant::run($this->organizationId, function () {
            $organization = Organization::find($this->organizationId);
            $export = $organization?->reportExports()->with('user')->find($this->exportId);

            // Deleted meanwhile, or already picked up.
            if ($export === null || $export->status !== 'queued') {
                return;
            }

            $export->update(['status' => 'running']);

            try {
                $this->build($organization, $export);
            } catch (Throwable $exception) {
                // The details go to the log; the person sees only that it failed.
                report($exception);
                $export->update(['status' => 'failed', 'error' => Str::limit(class_basename($exception), 100)]);

                return;
            }

            Notifier::reportReady($export);
        });
    }

    /** The worker gave up on the job (a timeout, a crash): do not leave the export "running". */
    public function failed(?Throwable $exception): void
    {
        Tenant::run($this->organizationId, fn () => ReportExport::whereKey($this->exportId)
            ->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => Str::limit(class_basename($exception ?? 'Error'), 100)]));
    }

    private function build(Organization $organization, ReportExport $export): void
    {
        $ledger = ExpenseLedger::for($organization, (array) $export->params);
        $disk = (string) config('tracker.attachments_disk');
        $path = "org-{$organization->getKey()}/exports/".Str::uuid().'.'.$export->format;
        $local = tempnam(sys_get_temp_dir(), 'export');

        // Column titles and status names in the language of the person who asked.
        $locale = app()->getLocale();
        app()->setLocale(Notifier::localeFor($export->user));

        try {
            $ledger->writeTo($local, $export->format);

            $stream = fopen($local, 'r');
            Storage::disk($disk)->writeStream($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            app()->setLocale($locale);
            @unlink($local);
        }

        $export->update(['status' => 'done', 'disk' => $disk, 'path' => $path, 'expires_at' => now()->addHours(24), 'error' => null]);
    }
}
