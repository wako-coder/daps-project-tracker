<?php

namespace App\Http\Controllers\Collaboration;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Audit;
use App\Support\Collaboration\Mentions;
use App\Support\Notifications\Notifier;
use App\Support\Tasks\TaskPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Comments on a task. $comment always belongs to $task, $task to $project and
 * $project to $organization: each is looked up through its parent.
 */
class CommentController extends Controller
{
    private const RULES = ['body' => ['required', 'string', 'max:5000']];

    public function store(Request $request, Organization $organization, Project $project, Task $task): RedirectResponse
    {
        $data = $request->validate(self::RULES);

        $comment = DB::transaction(function () use ($request, $organization, $task, $data) {
            $comment = $task->comments()->make(['body' => $data['body']]);
            $comment->user_id = $request->user()->getKey();
            $comment->save();

            Audit::record($organization, 'comment.created', $comment, [], $task->reference(), $task->project_id);

            return $comment;
        });

        Notifier::commentAdded($comment, $request->user(), Mentions::for($organization)->users($comment->body));

        return redirect()->to(TaskPage::url($organization, $project, $task, 'comments'))->with('status', __('Comment added.'));
    }

    public function update(Request $request, Organization $organization, Project $project, Task $task, Comment $comment): RedirectResponse
    {
        // Only the person who wrote it.
        abort_unless($comment->user_id === $request->user()->getKey(), 403);

        $data = $request->validateWithBag('comment_'.$comment->getKey(), self::RULES);

        if ($data['body'] !== $comment->body) {
            $comment->update(['body' => $data['body'], 'edited_at' => now()]);
        }

        return redirect()->to(TaskPage::url($organization, $project, $task, 'comments'))->with('status', __('Comment updated.'));
    }

    public function destroy(Request $request, Organization $organization, Project $project, Task $task, Comment $comment): RedirectResponse
    {
        // The person who wrote it, or someone who manages the organization.
        abort_unless($comment->user_id === $request->user()->getKey() || $request->user()->can('manage', $organization), 403);

        DB::transaction(function () use ($organization, $task, $comment) {
            $comment->delete();

            Audit::record($organization, 'comment.deleted', $comment, [], $task->reference(), $task->project_id);
        });

        return redirect()->to(TaskPage::url($organization, $project, $task, 'comments'))->with('status', __('Comment deleted.'));
    }
}
