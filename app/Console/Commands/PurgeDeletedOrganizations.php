<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps the promise made on the "Delete this organization" form: 30 days
 * after an organization is deleted, its rows and its files are erased for good.
 */
class PurgeDeletedOrganizations extends Command
{
    public const KEEP_DAYS = 30;

    protected $signature = 'organizations:purge';

    protected $description = 'Erase organizations that were deleted more than 30 days ago';

    public function handle(): int
    {
        $purged = 0;

        Organization::onlyTrashed()->where('deleted_at', '<', now()->subDays(self::KEEP_DAYS))->each(function (Organization $organization) use (&$purged) {
            $id = $organization->getKey();

            Tenant::run($organization, function () use ($organization, $id) {
                // Every disk a file of this organization was ever put on.
                $disks = DB::table('attachments')->where('organization_id', $id)->distinct()->pluck('disk')
                    ->merge(DB::table('report_exports')->where('organization_id', $id)->whereNotNull('disk')->distinct()->pluck('disk'))
                    ->push((string) config('tracker.attachments_disk'))->unique();

                DB::transaction(function () use ($organization) {
                    // The audit log refuses deletes except during a purge of the whole organization.
                    DB::statement("select set_config('app.audit_purge', 'on', true)");
                    $organization->forceDelete();
                });

                // Files go after the rows are gone for certain.
                foreach ($disks as $disk) {
                    Storage::disk($disk)->deleteDirectory("org-{$id}");
                }
            });

            $purged++;
        });

        $this->info("Erased {$purged} organizations.");

        return self::SUCCESS;
    }
}
