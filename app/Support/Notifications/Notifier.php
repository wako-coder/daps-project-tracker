<?php

namespace App\Support\Notifications;

use App\Enums\ExpenseStatus;
use App\Jobs\SendTelegramMessage;
use App\Models\Comment;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ReportExport;
use App\Models\Task;
use App\Models\User;
use App\Notifications\ActivityEmail;
use App\Notifications\ActivityNotification;
use App\Support\Billing\PlanLimits;
use App\Support\Integrations\Telegram;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The one place the rest of the application announces things people may want
 * to be told about. Controllers call these methods; this class decides who is
 * notified and how (in the app, by email), honouring each person's preferences.
 *
 * Never notifies the person who did the thing ($actor), and never someone who
 * is not a member of the organization concerned.
 *
 * What is stored with a notification is a text key and its parameters, not a
 * finished sentence, so each reader sees it in their own language (see text()).
 */
class Notifier
{
    /** Kinds of notification, as stored in notification_preferences.event. */
    public const EVENTS = ['task_assigned', 'mentioned', 'task_commented', 'task_due', 'member_added', 'expense_submitted', 'expense_decided', 'budget_alert', 'report_ready'];

    /** Kinds that are emailed as they happen. Every other kind waits for the daily digest. */
    public const EMAILED_AT_ONCE = ['task_assigned', 'mentioned', 'expense_decided', 'budget_alert'];

    private const TEXT_ASSIGNED = ':actor assigned :task to you';

    private const TEXT_MENTIONED = ':actor mentioned you in a comment on :task';

    private const TEXT_COMMENTED = ':actor commented on :task';

    private const TEXT_DOCUMENT_MENTION = ':actor mentioned you in the document :document';

    private const TEXT_DUE_TOMORROW = ':task is due tomorrow';

    private const TEXT_OVERDUE = ':task is overdue';

    private const TEXT_MEMBER_ADDED = ':actor added you to :organization';

    private const TEXT_EXPENSE_SUBMITTED = ':actor submitted an expense of :amount on :project';

    private const TEXT_EXPENSE_APPROVED = ':actor approved your expense of :amount on :project';

    private const TEXT_EXPENSE_REJECTED = ':actor rejected your expense of :amount on :project';

    private const TEXT_BUDGET_ALERT = ':project has used :percent% of its budget';

    private const TEXT_REPORT_READY = 'Your report export is ready to download';

    /** A task was given to someone (on creation or by changing the assignee). */
    public static function taskAssigned(Task $task, ?User $actor): void
    {
        $organization = $task->organization;

        foreach (self::recipients($organization, [$task->assignee], $actor) as $user) {
            self::send($user, self::taskData('task_assigned', self::TEXT_ASSIGNED, $task, $organization, $actor));
        }
    }

    /**
     * A comment was added. Notifies the people it @mentions, and the task's
     * assignee and creator. Someone who is both gets the mention only.
     *
     * @param  iterable<User>  $mentioned  members named in the comment
     */
    public static function commentAdded(Comment $comment, ?User $actor, iterable $mentioned = []): void
    {
        $task = $comment->task;
        $organization = $task->organization;
        $extra = ['comment_id' => $comment->getKey()];

        $mentioned = self::recipients($organization, $mentioned, $actor);

        foreach ($mentioned as $user) {
            self::send($user, self::taskData('mentioned', self::TEXT_MENTIONED, $task, $organization, $actor) + $extra);
        }

        $others = collect([$task->assignee, $task->creator])
            ->filter()
            ->reject(fn (User $user) => $mentioned->contains(fn (User $done) => $done->is($user)));

        foreach (self::recipients($organization, $others, $actor) as $user) {
            self::send($user, self::taskData('task_commented', self::TEXT_COMMENTED, $task, $organization, $actor) + $extra);
        }
    }

    /**
     * Members were @mentioned in a project document.
     *
     * @param  iterable<User>  $mentioned
     */
    public static function documentMention(Document $document, ?User $actor, iterable $mentioned): void
    {
        $organization = $document->project->organization;

        foreach (self::recipients($organization, $mentioned, $actor) as $user) {
            self::send($user, [
                'event' => 'mentioned',
                'organization_id' => $organization->getKey(),
                'organization' => $organization->name,
                'text_key' => self::TEXT_DOCUMENT_MENTION,
                'text_params' => ['actor' => $actor?->name, 'document' => $document->title],
                'url' => route('documents.show', [$organization->getKey(), $document->project_id, $document->getKey()], false),
                'actor' => $actor?->name,
            ]);
        }
    }

    /** Telegram is part of the plan of the organization the notification is about. */
    private static function telegramAllowed(array $data): bool
    {
        $organization = isset($data['organization_id']) ? Organization::find($data['organization_id']) : null;

        return $organization !== null && PlanLimits::for($organization)->allows('connections');
    }

    /** Someone was added to an organization. */
    public static function memberAdded(User $member, Organization $organization, ?User $actor): void
    {
        foreach (self::recipients($organization, [$member], $actor) as $user) {
            self::send($user, [
                'event' => 'member_added',
                'organization_id' => $organization->getKey(),
                'organization' => $organization->name,
                'text_key' => self::TEXT_MEMBER_ADDED,
                'text_params' => ['actor' => $actor?->name, 'organization' => $organization->name],
                'url' => route('organizations.show', $organization, false),
                'actor' => $actor?->name,
            ]);
        }
    }

    /**
     * Remind the assignee of an open task that is due tomorrow or overdue.
     * At most once per task per day ($today is the organization's date).
     * Returns true when a reminder was sent.
     */
    /** An expense is waiting for approval: tell everyone who can approve it. */
    public static function expenseSubmitted(Expense $expense, ?User $actor): void
    {
        $organization = Organization::findOrFail($expense->organization_id);
        $managers = $organization->users()->wherePivotIn('role', ['owner', 'admin'])->get();

        foreach (self::recipients($organization, $managers, $actor) as $user) {
            self::send($user, self::expenseData('expense_submitted', self::TEXT_EXPENSE_SUBMITTED, $expense, $organization, $actor));
        }
    }

    /** An expense was approved or rejected: tell the person who submitted it. */
    public static function expenseDecided(Expense $expense, ?User $actor): void
    {
        $organization = Organization::findOrFail($expense->organization_id);
        $text = $expense->status === ExpenseStatus::Rejected ? self::TEXT_EXPENSE_REJECTED : self::TEXT_EXPENSE_APPROVED;

        foreach (self::recipients($organization, [$expense->submitter], $actor) as $user) {
            self::send($user, self::expenseData('expense_decided', $text, $expense, $organization, $actor));
        }
    }

    /** A project has used $threshold percent of its budget: tell the owner, the admins and the project's manager. */
    public static function budgetThreshold(Project $project, int $threshold, int $percent): void
    {
        $organization = Organization::findOrFail($project->organization_id);
        $people = $organization->users()->wherePivotIn('role', ['owner', 'admin'])->get()->push($project->manager);

        foreach (self::recipients($organization, $people, null) as $user) {
            self::send($user, [
                'event' => 'budget_alert',
                'organization_id' => $organization->getKey(),
                'organization' => $organization->name,
                'text_key' => self::TEXT_BUDGET_ALERT,
                'text_params' => ['project' => $project->name, 'percent' => $percent],
                'url' => route('projects.show', [$organization, $project], false),
                'actor' => null,
                'project_id' => $project->getKey(),
                'threshold' => $threshold,
            ]);
        }
    }

    /** A report file asked for in the background is ready: tell the person who asked. */
    public static function reportReady(ReportExport $export): void
    {
        $organization = Organization::findOrFail($export->organization_id);

        foreach (self::recipients($organization, [$export->user], null) as $user) {
            self::send($user, [
                'event' => 'report_ready',
                'organization_id' => $organization->getKey(),
                'organization' => $organization->name,
                'text_key' => self::TEXT_REPORT_READY,
                'text_params' => [],
                'url' => route('reports.index', $organization, false),
                'actor' => null,
                'report_export_id' => $export->getKey(),
            ]);
        }
    }

    /** @return array<string, mixed> */
    private static function expenseData(string $event, string $textKey, Expense $expense, Organization $organization, ?User $actor): array
    {
        $project = $expense->project;

        return [
            'event' => $event,
            'organization_id' => $organization->getKey(),
            'organization' => $organization->name,
            'text_key' => $textKey,
            'text_params' => ['actor' => $actor?->name, 'amount' => Money::format($expense->amount_santim), 'project' => $project->name],
            'url' => Route::has('expenses.show')
                ? route('expenses.show', [$organization, $expense], false)
                : route('projects.show', [$organization, $project], false),
            'actor' => $actor?->name,
            'expense_id' => $expense->getKey(),
        ];
    }

    public static function taskDue(Task $task, CarbonInterface $today): bool
    {
        if ($task->due_date === null || $task->assignee === null) {
            return false;
        }

        $due = $task->due_date->toDateString();
        $overdue = $due < $today->toDateString();

        // Due today or later than tomorrow: nothing to say yet.
        if (! $overdue && $due !== $today->copy()->addDay()->toDateString()) {
            return false;
        }

        $organization = $task->organization;
        $reminder = $task->getKey().':'.$today->toDateString();
        $sent = false;

        foreach (self::recipients($organization, [$task->assignee], null) as $user) {
            if ($user->notifications()->where('data->reminder', $reminder)->exists()) {
                continue;
            }

            self::send($user, self::taskData('task_due', $overdue ? self::TEXT_OVERDUE : self::TEXT_DUE_TOMORROW, $task, $organization, null) + ['reminder' => $reminder]);
            $sent = true;
        }

        return $sent;
    }

    /**
     * The sentence for a stored notification, in the current language.
     * Each text is written out here so the translation check finds it.
     *
     * @param  array<string, mixed>  $data  a notification's stored data
     */
    public static function text(array $data): string
    {
        $params = array_map(fn ($value) => (string) $value, (array) ($data['text_params'] ?? []));

        if (($params['actor'] ?? '') === '') {
            $params['actor'] = __('Someone');
        }

        return match ($data['text_key'] ?? null) {
            self::TEXT_ASSIGNED => __(':actor assigned :task to you', $params),
            self::TEXT_MENTIONED => __(':actor mentioned you in a comment on :task', $params),
            self::TEXT_COMMENTED => __(':actor commented on :task', $params),
            self::TEXT_DOCUMENT_MENTION => __(':actor mentioned you in the document :document', $params),
            self::TEXT_DUE_TOMORROW => __(':task is due tomorrow', $params),
            self::TEXT_OVERDUE => __(':task is overdue', $params),
            self::TEXT_MEMBER_ADDED => __(':actor added you to :organization', $params),
            self::TEXT_EXPENSE_SUBMITTED => __(':actor submitted an expense of :amount on :project', $params),
            self::TEXT_EXPENSE_APPROVED => __(':actor approved your expense of :amount on :project', $params),
            self::TEXT_EXPENSE_REJECTED => __(':actor rejected your expense of :amount on :project', $params),
            self::TEXT_BUDGET_ALERT => __(':project has used :percent% of its budget', $params),
            self::TEXT_REPORT_READY => __('Your report export is ready to download', $params),
            default => __('You have a new notification'),
        };
    }

    /**
     * The name of each kind of notification, for the preferences form.
     *
     * @return array<string, string>
     */
    public static function eventLabels(): array
    {
        return [
            'task_assigned' => __('A task is assigned to me'),
            'mentioned' => __('I am mentioned in a comment'),
            'task_commented' => __('Someone comments on my task'),
            'task_due' => __('My task is due tomorrow or overdue'),
            'member_added' => __('I am added to an organization'),
            'expense_submitted' => __('An expense is waiting for my approval'),
            'expense_decided' => __('My expense is approved or rejected'),
            'budget_alert' => __('A project reaches 80% or 100% of its budget'),
            'report_ready' => __('A report I asked for is ready to download'),
        ];
    }

    /**
     * Where a stored notification leads, but only if that is a path on this
     * site: one leading slash, never "//host" or "/\host" or a full address.
     */
    public static function safePath(mixed $url): ?string
    {
        return is_string($url) && preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $url) === 1 ? $url : null;
    }

    public static function localeFor(User $user): string
    {
        return $user->locale ?? config('app.locale');
    }

    /**
     * The given people, without the actor, without repeats, and only those who
     * are members of the organization right now.
     *
     * @param  iterable<User|null>  $users
     * @return Collection<int, User>
     */
    private static function recipients(Organization $organization, iterable $users, ?User $actor): Collection
    {
        $users = collect($users)
            ->filter()
            ->reject(fn (User $user) => $actor !== null && $user->is($actor))
            ->unique(fn (User $user) => $user->getKey())
            ->values();

        if ($users->isEmpty()) {
            return $users;
        }

        $memberIds = $organization->users()
            ->whereKey($users->map(fn (User $user) => $user->getKey())->all())
            ->pluck('users.id')
            ->all();

        return $users->filter(fn (User $user) => in_array($user->getKey(), $memberIds))->values();
    }

    /** @return array<string, mixed> */
    private static function taskData(string $event, string $textKey, Task $task, Organization $organization, ?User $actor): array
    {
        $parameters = ['organization' => $organization->getKey(), 'project' => $task->project_id, 'task' => $task->getKey()];

        return [
            'event' => $event,
            'organization_id' => $organization->getKey(),
            'organization' => $organization->name,
            'text_key' => $textKey,
            'text_params' => ['actor' => $actor?->name, 'task' => $task->reference().' '.$task->title],
            // The task page is another module's; until it exists, the project page shows the task.
            'url' => Route::has('tasks.show')
                ? route('tasks.show', $parameters, false)
                : route('projects.show', ['organization' => $organization->getKey(), 'project' => $task->project_id], false),
            'actor' => $actor?->name,
            'task_id' => $task->getKey(),
        ];
    }

    /**
     * Deliver one notification to one person, by the channels they have left on.
     *
     * @param  array<string, mixed>  $data
     */
    private static function send(User $user, array $data): void
    {
        $preference = $user->notificationPreferences()->where('event', $data['event'])->first();
        $emailNow = ($preference?->email ?? true) && in_array($data['event'], self::EMAILED_AT_ONCE, true);

        if ($preference?->in_app ?? true) {
            $notification = new ActivityNotification($data);
            $notification->id = (string) Str::uuid();
            $user->notify($notification);

            // It is going out by email now, so the daily digest leaves it out.
            if ($emailNow) {
                $user->notifications()->whereKey($notification->id)->update(['digested_at' => now()]);
            }
        }

        if ($emailNow) {
            // A mail problem must not undo the thing that was just done.
            rescue(fn () => $user->notify((new ActivityEmail($data))->locale(self::localeFor($user))));
        }

        if ($user->telegram_chat_id && Telegram::enabled() && ($preference?->telegram ?? true) && self::telegramAllowed($data)) {
            $previous = app()->getLocale();
            app()->setLocale(self::localeFor($user));
            try {
                $text = self::text($data);
            } finally {
                app()->setLocale($previous);
            }
            $link = self::safePath($data['url'] ?? null);
            rescue(fn () => SendTelegramMessage::dispatch((int) $user->telegram_chat_id, $text.($link ? "\n".url($link) : '')));
        }
    }
}
