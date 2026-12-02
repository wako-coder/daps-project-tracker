<?php

namespace App\Support\Integrations;

use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Billing\PlanLimits;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Private calendar feeds (iCalendar) for Google Calendar, Outlook and phones:
 * one per person (their tasks) and one per project (its tasks and milestones).
 * Each is reached by a long random token in its URL, kept encrypted (to show
 * again) and hashed (to look up). Making a new link stops the old one.
 */
class CalendarFeed
{
    /** Make (or replace) the token of a person or project; returns the feed URL. */
    public static function reset(User|Project $owner): string
    {
        $token = Str::random(48);
        $owner->forceFill(['calendar_token' => $token, 'calendar_token_hash' => hash('sha256', $token)])->save();

        return self::url($owner);
    }

    public static function url(User|Project $owner): ?string
    {
        if (blank($owner->calendar_token)) {
            return null;
        }

        return $owner instanceof User
            ? route('calendar.person', $owner->calendar_token)
            : route('calendar.project', $owner->calendar_token);
    }

    public static function forPerson(User $user): string
    {
        $events = collect();

        // The person's own memberships, then each organization in its own tenant context.
        foreach (Tenant::bypass(fn () => $user->organizations()->get()) as $organization) {
            if ($organization->isSuspended() || ! Tenant::run($organization, fn () => PlanLimits::for($organization)->allows('connections'))) {
                continue;
            }

            $events = $events->merge(Tenant::run($organization, fn () => Task::with('project:id,code,name,organization_id')
                ->where('assignee_id', $user->id)
                ->whereNotNull('due_date')
                ->where('due_date', '>=', now()->subDays(60)->toDateString())
                ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
                ->get()
                ->map(fn (Task $task) => self::taskEvent($task, $organization->name))));
        }

        return self::calendar(__('My tasks'), $events);
    }

    public static function forProject(Project $project): string
    {
        $tasks = $project->tasks()->whereNotNull('due_date')->where('due_date', '>=', now()->subDays(60)->toDateString())->get()
            ->each->setRelation('project', $project)
            ->map(fn (Task $task) => self::taskEvent($task, $project->name));

        $milestones = $project->milestones()->whereNotNull('due_date')->get()->map(fn (Milestone $m) => [
            'uid' => "milestone-{$m->id}",
            'date' => $m->due_date->format('Ymd'),
            'end' => $m->due_date->copy()->addDay()->format('Ymd'),
            'summary' => '◆ '.$m->name,
            'description' => $project->name,
            'url' => route('projects.show', [$project->organization_id, $project->id]),
        ]);

        return self::calendar($project->name, $tasks->merge($milestones));
    }

    /** @return array<string, string> */
    private static function taskEvent(Task $task, string $context): array
    {
        $done = $task->status === TaskStatus::Done ? '✓ ' : '';

        return [
            'uid' => "task-{$task->id}",
            'date' => $task->due_date->format('Ymd'),
            'end' => $task->due_date->copy()->addDay()->format('Ymd'),
            'summary' => $done.$task->reference().' '.$task->title,
            'description' => $context.' · '.$task->status->label(),
            'url' => route('tasks.show', [$task->organization_id, $task->project_id, $task->id]),
        ];
    }

    /** @param  Collection<int, array<string, string>>  $events */
    private static function calendar(string $name, Collection $events): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'project-tracker';
        $stamp = now()->utc()->format('Ymd\THis\Z');

        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Project Tracker//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($name), 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];

        foreach ($events as $event) {
            array_push($lines,
                'BEGIN:VEVENT',
                "UID:{$event['uid']}@{$host}",
                "DTSTAMP:{$stamp}",
                "DTSTART;VALUE=DATE:{$event['date']}",
                "DTEND;VALUE=DATE:{$event['end']}",
                'SUMMARY:'.self::escape($event['summary']),
                'DESCRIPTION:'.self::escape($event['description']),
                'URL:'.$event['url'],
                'TRANSP:TRANSPARENT',
                'END:VEVENT',
            );
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }

    /** Lines longer than 75 bytes continue on the next line after a space (RFC 5545). */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > ($out === '' ? 75 : 74)) {
                $out .= ($out === '' ? '' : "\r\n ").$current;
                $current = '';
            }
            $current .= $char;
        }

        return $out."\r\n ".$current;
    }
}
