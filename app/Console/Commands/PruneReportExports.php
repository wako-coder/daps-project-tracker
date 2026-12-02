<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\ReportExport;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Removes report files that are past their 24 hours, with their rows, and
 * marks as failed any export that has sat unfinished for over a day.
 * Works through one organization at a time, inside its tenant context.
 */
class PruneReportExports extends Command
{
    protected $signature = 'reports:prune-exports';

    protected $description = 'Delete expired report exports and mark stuck ones as failed';

    public function handle(): int
    {
        $deleted = 0;
        $failed = 0;

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$deleted, &$failed) {
            [$gone, $stuck] = Tenant::run($organization, fn () => $this->prune($organization));
            $deleted += $gone;
            $failed += $stuck;
        });

        $this->info("Deleted {$deleted} expired exports; marked {$failed} stuck exports as failed.");

        return self::SUCCESS;
    }

    /** @return array{int, int} */
    private function prune(Organization $organization): array
    {
        $deleted = 0;

        $organization->reportExports()->where('expires_at', '<', now())->chunkById(200, function ($exports) use (&$deleted) {
            foreach ($exports as $export) {
                /** @var ReportExport $export */
                if ($export->disk !== null && $export->path !== null) {
                    Storage::disk($export->disk)->delete($export->path);
                }

                $export->delete();
                $deleted++;
            }
        });

        $failed = $organization->reportExports()
            ->whereIn('status', ['queued', 'running'])
            ->where('created_at', '<', now()->subDay())
            ->update(['status' => 'failed', 'error' => 'Timed out']);

        return [$deleted, $failed];
    }
}
