<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\AttachmentStore;
use App\Support\TaskPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files attached to tasks. $attachment is always looked up through
 * $organization, so another organization's id is a 404.
 */
class AttachmentController extends Controller
{
    /** Every file in the project, newest first. */
    public function index(Organization $organization, Project $project): View
    {
        return view('projects.files', [
            'organization' => $organization,
            'project' => $project,
            'attachments' => $organization->attachments()
                ->where('project_id', $project->getKey())
                ->with(['uploader', 'attachable'])
                ->latest()
                ->latest('id')
                ->paginate(25),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project, Task $task): RedirectResponse
    {
        $request->validate([
            // "mimes" looks at the file's content, not at the name the client gave it.
            'file' => ['required', 'file', 'mimes:'.implode(',', AttachmentStore::TYPES), 'max:'.AttachmentStore::MAX_KILOBYTES],
        ]);

        AttachmentStore::put($task, $request->file('file'), $request->user());

        return redirect()->to(TaskPage::url($organization, $project, $task, 'files'))->with('status', __('File uploaded.'));
    }

    public function show(Organization $organization, Attachment $attachment): Response
    {
        return AttachmentStore::download($attachment);
    }

    public function destroy(Request $request, Organization $organization, Attachment $attachment): RedirectResponse
    {
        // The person who uploaded it, or someone who manages the organization.
        abort_unless($attachment->uploaded_by === $request->user()->getKey() || $request->user()->can('manage', $organization), 403);

        $task = $attachment->attachable;
        $project = $task instanceof Task ? $task->project : null;

        AttachmentStore::delete($attachment);

        return redirect()
            ->to($project ? TaskPage::url($organization, $project, $task, 'files') : route('organizations.show', $organization))
            ->with('status', __('File deleted.'));
    }
}
