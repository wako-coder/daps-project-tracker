<?php

namespace App\Support;

use App\Models\Comment;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;

/**
 * The one place the rest of the application announces things people may want
 * to be told about. Controllers call these methods; this class decides who is
 * notified and how (in the app, by email), honouring each person's preferences.
 *
 * Never notifies the person who did the thing ($actor).
 */
class Notifier
{
    /** Kinds of notification, as stored in notification_preferences.event. */
    public const EVENTS = ['task_assigned', 'mentioned', 'task_commented', 'task_due', 'member_added'];

    /** A task was given to someone (on creation or by changing the assignee). */
    public static function taskAssigned(Task $task, ?User $actor): void
    {
        //
    }

    /**
     * A comment was added. Notifies the people it @mentions, and the task's
     * assignee and creator.
     *
     * @param  iterable<User>  $mentioned  members named in the comment
     */
    public static function commentAdded(Comment $comment, ?User $actor, iterable $mentioned = []): void
    {
        //
    }

    /** Someone was added to an organization. */
    public static function memberAdded(User $member, Organization $organization, ?User $actor): void
    {
        //
    }
}
