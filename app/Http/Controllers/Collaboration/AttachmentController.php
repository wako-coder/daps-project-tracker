<?php

namespace App\Http\Controllers\Collaboration;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Collaboration\AttachmentStore;
use App\Support\Tasks\TaskPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files attached to tasks, and the receipts of expenses. $attachment is always looked up through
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
            'file' => ['required', ...AttachmentStore::rules()],
        ]);

        AttachmentStore::put($task, $request->file('file'), $request->user());

        return redirect()->to(TaskPage::url($organization, $project, $task, 'files'))->with('status', __('File uploaded.'));
    }

    public function storeLink(Request $request, Organization $organization, Project $project, Task $task): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2000', 'url:https', function (string $attribute, mixed $value, \Closure $fail) {
                if (AttachmentStore::linkService((string) $value) === null) {
                    $fail(__('Use a share link from Google Drive, OneDrive, SharePoint, Dropbox or Box.'));
                }
            }],
            'title' => ['nullable', 'string', 'max:200'],
        ]);

        AttachmentStore::link($task, $data['url'], $data['title'] ?? null, $request->user());

        return redirect()->to(TaskPage::url($organization, $project, $task, 'files'))->with('status', __('Link added.'));
    }

    public function show(Organization $organization, Attachment $attachment): Response
    {
        return AttachmentStore::download($attachment);
    }

    public function destroy(Request $request, Organization $organization, Attachment $attachment): RedirectResponse
    {
        $owner = $attachment->attachable;

        // A receipt is evidence: only the person who entered the expense removes
        // it, and only while the expense can still be edited. Not even a manager
        // removes one after the expense has been submitted.
        if ($owner instanceof Expense) {
            abort_unless($request->user()->can('update', $owner), 403);

            AttachmentStore::delete($attachment);

            return redirect()->route('expenses.show', [$organization, $owner])->with('status', __('Receipt deleted.'));
        }

        // Any other file with an expense as its owner type (the expense is gone): managers only.
        abort_if($attachment->attachable_type === 'expense' && ! $request->user()->can('manage', $organization), 403);

        // The person who uploaded it, or someone who manages the organization.
        abort_unless($attachment->uploaded_by === $request->user()->getKey() || $request->user()->can('manage', $organization), 403);

        $task = $owner;
        $project = $task instanceof Task ? $task->project : null;

        AttachmentStore::delete($attachment);

        return redirect()
            ->to($project ? TaskPage::url($organization, $project, $task, 'files') : route('organizations.show', $organization))
            ->with('status', __('File deleted.'));
    }
}
