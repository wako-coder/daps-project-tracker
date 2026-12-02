<?php

namespace App\Http\Controllers\Projects;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectGuest;
use App\Models\Task;
use App\Support\Audit;
use App\Support\Collaboration\AttachmentStore;
use App\Support\Notifications\Notifier;
use App\Support\Projects\Documents;
use App\Support\Projects\GuestAccess;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages a guest sees: the projects shared with them, a project's tasks
 * and milestones, a task with its comments and files. Nothing about money.
 *
 * Not under /orgs/{organization}: a guest is not a member. Every action
 * starts from the guest's own link to the project (GuestAccess::find) and
 * then works inside that organization only.
 */
class SharedProjectController extends Controller
{
    public function index(Request $request): View
    {
        return view('shared.index', ['guests' => GuestAccess::projectsOf($request->user())]);
    }

    public function showInvitation(Request $request, string $token): View
    {
        $invitation = GuestAccess::invitation($token, $request->user());
        abort_if($invitation === null, 404);

        return view('shared.invitation', ['invitation' => $invitation, 'token' => $token]);
    }

    public function acceptInvitation(Request $request, string $token): RedirectResponse
    {
        $invitation = GuestAccess::invitation($token, $request->user());
        abort_if($invitation === null, 404);

        // The link was sent to this address, so opening it proves the address is theirs.
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->markEmailAsVerified();
        }

        $projectId = $invitation->project_id;
        $isMember = $request->user()->roleIn($invitation->project->organization) !== null;
        GuestAccess::accept($invitation, $request->user());

        return $isMember
            ? redirect()->route('projects.show', [$invitation->organization_id, $projectId])
            : redirect()->route('shared.show', $projectId)->with('status', __('You can now follow this project.'));
    }

    public function show(Request $request, int $projectId): View
    {
        return $this->inside($request, $projectId, function (ProjectGuest $guest, Project $project) {
            $tasks = $project->tasks()->with('assignee:id,name')->whereNull('parent_id')->orderBy('number')->get()
                ->each->setRelation('project', $project);

            return view('shared.show', [
                'guest' => $guest,
                'project' => $project,
                'tasks' => $tasks,
                'milestones' => $project->milestones()->get(),
                'documents' => Document::where('project_id', $project->id)->orderBy('title')->get(['id', 'title', 'parent_id']),
                'counts' => [
                    'total' => $tasks->count(),
                    'done' => $tasks->where('status', TaskStatus::Done)->count(),
                    'overdue' => $tasks->filter->isOverdue()->count(),
                ],
            ]);
        });
    }

    public function task(Request $request, int $projectId, int $taskId): View
    {
        return $this->inside($request, $projectId, function (ProjectGuest $guest, Project $project) use ($taskId) {
            $task = $project->tasks()->with(['assignee:id,name', 'milestone', 'subtasks'])->findOrFail($taskId)->setRelation('project', $project);

            return view('shared.task', [
                'guest' => $guest,
                'project' => $project,
                'task' => $task,
                'comments' => $task->comments()->with('author:id,name')->get(),
                'attachments' => $task->attachments()->get(),
            ]);
        });
    }

    public function document(Request $request, int $projectId, int $documentId): View
    {
        return $this->inside($request, $projectId, function (ProjectGuest $guest, Project $project) use ($documentId) {
            $document = Document::where('project_id', $project->id)->findOrFail($documentId);

            return view('shared.document', [
                'project' => $project,
                'document' => $document,
                'html' => Documents::html($document, $project, fn (int $taskId) => route('shared.task', [$project->id, $taskId])),
            ]);
        });
    }

    public function comment(Request $request, int $projectId, int $taskId): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return $this->inside($request, $projectId, function (ProjectGuest $guest, Project $project) use ($request, $taskId, $data) {
            abort_unless($guest->can_comment, 403);
            $task = $project->tasks()->findOrFail($taskId)->setRelation('project', $project);

            $comment = $task->comments()->make(['body' => $data['body']]);
            $comment->user_id = $request->user()->id;
            $comment->save();
            Audit::record($project->organization_id, 'comment.created', $comment, ['by_guest' => $request->user()->email], $task->reference(), $project->id);
            // The assignee and creator hear of it like any comment. A guest cannot @mention.
            Notifier::commentAdded($comment, $request->user());

            return redirect()->route('shared.task', [$project->id, $task->id])->with('status', __('Comment added.'));
        });
    }

    public function file(Request $request, int $projectId, int $attachmentId): Response
    {
        return $this->inside($request, $projectId, function (ProjectGuest $guest, Project $project) use ($attachmentId) {
            // A file of one of this project's tasks; never an expense receipt.
            $attachment = Attachment::where('project_id', $project->id)->where('attachable_type', 'task')->findOrFail($attachmentId);

            return AttachmentStore::download($attachment);
        });
    }

    /** Find the guest's link to the project, then run inside that organization. */
    private function inside(Request $request, int $projectId, Closure $callback): mixed
    {
        $guest = GuestAccess::find($request->user(), $projectId);

        return Tenant::run($guest->organization_id, fn () => $callback($guest, Project::whereNull('archived_at')->findOrFail($projectId)));
    }
}
