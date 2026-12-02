<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * "Someone else changed this page": a short fingerprint of a project's or a
 * task's data, drawn into the page and asked for again every 20 seconds by
 * the page (resources/js/app.js, liveChanges). The audit log already records
 * every change, so the newest entry about the page is the fingerprint.
 */
final class LiveChanges
{
    /** @return array{stamp: string, by: ?string, by_id: ?int} */
    public static function forProject(Project $project): array
    {
        return self::describe(AuditEvent::where('project_id', $project->id)->latest('id')->first());
    }

    /** @return array{stamp: string, by: ?string, by_id: ?int} */
    public static function forTask(Task $task): array
    {
        $comments = DB::table('comments')->where('task_id', $task->id)->pluck('id')->all();
        $files = DB::table('attachments')->where('attachable_type', 'task')->where('attachable_id', $task->id)->pluck('id')->all();

        $latest = AuditEvent::where('project_id', $task->project_id)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', 'task')->where('subject_id', $task->id))
                ->orWhere(fn ($q) => $q->where('subject_type', 'comment')->whereIn('subject_id', $comments ?: [0]))
                ->orWhere(fn ($q) => $q->where('subject_type', 'attachment')->whereIn('subject_id', $files ?: [0])))
            ->latest('id')->first();

        // Deleting a comment or file removes it from the lists above, so their counts are part of the fingerprint too.
        $described = self::describe($latest);
        $described['stamp'] .= '-'.count($comments).'-'.count($files);

        return $described;
    }

    /** @return array{stamp: string, by: ?string, by_id: ?int} */
    private static function describe(?AuditEvent $event): array
    {
        return [
            'stamp' => (string) ($event?->id ?? 0),
            'by' => $event?->actor?->name,
            'by_id' => $event?->actor_id,
        ];
    }
}
