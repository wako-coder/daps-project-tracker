<?php

namespace App\Jobs;

use App\Models\TaskImport;
use App\Support\Tasks\TaskImporter;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs a confirmed task import inside its organization. Once only: an import is all or nothing. */
class ImportTasks implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $organizationId, public int $importId) {}

    public function handle(): void
    {
        Tenant::run($this->organizationId, function () {
            $import = TaskImport::with('project.organization')->find($this->importId);

            if ($import !== null && $import->status === 'queued') {
                TaskImporter::run($import);
            }
        });
    }
}
