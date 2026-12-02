<?php

namespace App\Support\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskImport;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Brings a CSV task list into a project: reads the file, guesses which
 * column is which (Asana, Trello and Jira exports are known), checks every
 * row, and creates the tasks in one transaction, all or none.
 *
 * Problems that would lose data (no title, a date that cannot be read) stop
 * the import until the file is fixed. Others are notes: a person who is not
 * a member is left unassigned, an unknown status becomes "To do".
 */
class TaskImporter
{
    public const MAX_ROWS = 5000;

    public const MAX_COLUMNS = 60;

    public const MAX_BYTES = 5 * 1024 * 1024;

    /** What a column can hold, apart from custom fields ("field:{id}"). */
    public const TARGETS = ['title', 'description', 'status', 'priority', 'assignee', 'start_date', 'due_date', 'labels', 'estimated_cost'];

    /** Column headers of other tools, lower case, and what they hold. */
    private const KNOWN = [
        'title' => ['title', 'name', 'task', 'task name', 'summary', 'card name', 'subject'],
        'description' => ['description', 'notes', 'details', 'card description'],
        'status' => ['status', 'state', 'list', 'list name', 'section/column', 'section', 'column', 'completed'],
        'priority' => ['priority', 'importance'],
        'assignee' => ['assignee', 'assignee email', 'assigned to', 'owner', 'members', 'responsible'],
        'start_date' => ['start date', 'start', 'start on', 'starts'],
        'due_date' => ['due date', 'due', 'due on', 'deadline', 'end date', 'finish'],
        'labels' => ['labels', 'label', 'tags', 'tag'],
        'estimated_cost' => ['estimated cost', 'cost', 'budget', 'amount'],
    ];

    private const DONE = ['done', 'complete', 'completed', 'closed', 'resolved', 'finished', 'true', 'yes'];

    private const IN_PROGRESS = ['in progress', 'in_progress', 'doing', 'started', 'in review', 'review', 'active'];

    /**
     * The file's header row and data rows.
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    public static function read(TaskImport $import): array
    {
        $text = Storage::disk((string) config('tracker.attachments_disk'))->get($import->path) ?? '';
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);

        // Excel on Windows often saves in its own code page rather than UTF-8.
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($text, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : (substr_count($firstLine, "\t") > substr_count($firstLine, ',') ? "\t" : ',');

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($row === [null] || trim(implode('', $row)) === '') {
                continue;
            }
            $rows[] = array_map(fn ($cell) => trim((string) $cell), array_slice($row, 0, self::MAX_COLUMNS));

            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($stream);

        $headers = array_shift($rows) ?? [];

        return [$headers, $rows];
    }

    /**
     * A first guess of what each column holds.
     *
     * @param  list<string>  $headers
     * @param  Collection<int, CustomField>  $fields
     * @return array<int, string> column => target
     */
    public static function guess(array $headers, Collection $fields): array
    {
        $mapping = [];
        $taken = [];

        foreach ($headers as $column => $header) {
            $name = mb_strtolower(trim($header));

            $field = $fields->first(fn (CustomField $f) => mb_strtolower($f->name) === $name);
            if ($field !== null) {
                $mapping[$column] = 'field:'.$field->id;

                continue;
            }

            foreach (self::KNOWN as $target => $names) {
                if (! isset($taken[$target]) && in_array($name, $names, true)) {
                    $mapping[$column] = $target;
                    $taken[$target] = true;
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * Check every row against the mapping.
     *
     * @return array{tasks: list<array<string, mixed>>, errors: array<int, list<string>>, notes: array<int, list<string>>}
     */
    public static function check(TaskImport $import, Project $project): array
    {
        [, $rows] = self::read($import);
        $mapping = array_filter((array) $import->mapping);
        $fields = CustomFields::for($project)->keyBy('id');
        $members = $project->organization->users()->get(['users.id', 'users.name', 'users.email']);

        $tasks = $errors = $notes = [];

        if (count($rows) > self::MAX_ROWS) {
            $errors[0][] = __('The file has more than :max rows. Split it into smaller files.', ['max' => self::MAX_ROWS]);
        }

        foreach (array_slice($rows, 0, self::MAX_ROWS) as $index => $row) {
            $line = $index + 2; // the header is line 1
            $task = ['line' => $line, 'labels' => [], 'fields' => []];
            $cell = fn (string $target) => ($column = array_search($target, $mapping, true)) === false ? '' : ($row[$column] ?? '');

            $task['title'] = Str::limit($cell('title'), 255, '');
            if ($task['title'] === '') {
                $errors[$line][] = __('There is no title.');
            }

            $task['description'] = Str::limit($cell('description'), 5000, '') ?: null;
            $task['status'] = self::status($cell('status'));
            $task['priority'] = self::priority($cell('priority'));

            foreach (['start_date', 'due_date'] as $target) {
                $value = $cell($target);
                $task[$target] = $value === '' ? null : self::date($value, $import->date_order);
                if ($value !== '' && $task[$target] === null) {
                    $errors[$line][] = __('The date ":value" cannot be read.', ['value' => $value]);
                }
            }
            if ($task['start_date'] && $task['due_date'] && $task['start_date'] > $task['due_date']) {
                $notes[$line][] = __('The start date was after the due date, so the start date was left out.');
                $task['start_date'] = null;
            }

            $cost = str_replace([',', ' ', 'ETB', 'Br'], '', $cell('estimated_cost'));
            $task['estimated_cost_santim'] = $cost === '' ? 0 : (preg_match(Money::PATTERN, $cost) ? Money::toSantim($cost) : null);
            if ($task['estimated_cost_santim'] === null) {
                $errors[$line][] = __('The cost ":value" is not an amount in Birr.', ['value' => $cell('estimated_cost')]);
            }

            $person = $cell('assignee');
            $task['assignee_id'] = null;
            if ($person !== '') {
                $first = trim(preg_split('/[,;]/', $person)[0]);
                $match = $members->first(fn (User $u) => mb_strtolower($u->email) === mb_strtolower($first) || mb_strtolower($u->name) === mb_strtolower($first));
                $task['assignee_id'] = $match?->id;
                if ($match === null) {
                    $notes[$line][] = __(':person is not a member, so the task is unassigned.', ['person' => $first]);
                }
            }

            $task['labels'] = collect(preg_split('/[,;]/', $cell('labels')))->map(fn ($l) => Str::limit(trim($l), 50, ''))->filter()->unique()->values()->all();

            foreach ($mapping as $column => $target) {
                if (! str_starts_with($target, 'field:') || ($field = $fields->get((int) substr($target, 6))) === null) {
                    continue;
                }
                $value = $row[$column] ?? '';
                if ($field->type === 'date' && $value !== '') {
                    $value = self::date($value, $import->date_order) ?? $value;
                }
                if ($field->type === 'checkbox') {
                    $value = in_array(mb_strtolower($value), [...self::DONE, '1', 'x', '✓'], true) ? '1' : '0';
                }
                if ($value !== '' && Validator::make(['v' => $value], ['v' => CustomFields::typeRules($field)])->fails()) {
                    $errors[$line][] = __(':value is not a valid :field.', ['value' => $value, 'field' => $field->name]);

                    continue;
                }
                $task['fields'][$field->id] = $value;
            }

            $tasks[] = $task;
        }

        if ($tasks === [] && ! isset($errors[0])) {
            $errors[0][] = __('The file has no rows under its header.');
        }

        return ['tasks' => $tasks, 'errors' => $errors, 'notes' => $notes];
    }

    /** Create the tasks, all or none. Run by the ImportTasks job. */
    public static function run(TaskImport $import): void
    {
        $project = $import->project;
        $checked = self::check($import, $project);

        if ($checked['errors'] !== []) {
            $import->forceFill(['status' => 'failed', 'result' => ['errors' => array_slice($checked['errors'], 0, 50, true)], 'finished_at' => now()])->save();

            return;
        }

        $import->forceFill(['status' => 'running'])->save();

        try {
            $newLabels = [];

            DB::transaction(function () use ($import, $project, $checked, &$newLabels) {
                Audit::summarized(fn () => Automations::paused(function () use ($import, $project, $checked, &$newLabels) {
                    $fields = CustomFields::for($project)->keyBy('id');
                    $labels = Label::all()->keyBy(fn (Label $l) => mb_strtolower($l->name));

                    foreach ($checked['tasks'] as $row) {
                        $task = $project->tasks()->make([
                            'title' => $row['title'],
                            'description' => $row['description'],
                            'status' => $row['status'],
                            'priority' => $row['priority'],
                            'assignee_id' => $row['assignee_id'],
                            'start_date' => $row['start_date'],
                            'due_date' => $row['due_date'],
                            'estimated_cost_santim' => $row['estimated_cost_santim'],
                        ]);
                        $task->created_by = $import->user_id;
                        $task->save();

                        $ids = [];
                        foreach ($row['labels'] as $name) {
                            $key = mb_strtolower($name);
                            if (! $labels->has($key)) {
                                $labels[$key] = $project->organization->labels()->create(['name' => $name, 'color' => '#6b7280']);
                                $newLabels[] = $name;
                            }
                            $ids[] = $labels[$key]->id;
                        }
                        if ($ids !== []) {
                            $task->labels()->attach(array_unique($ids));
                        }

                        foreach ($row['fields'] as $fieldId => $value) {
                            $stored = CustomFields::normalize($fields[$fieldId], $value);
                            if ($stored !== null) {
                                CustomFieldValue::create(['task_id' => $task->id, 'custom_field_id' => $fieldId, 'value' => $stored]);
                            }
                        }
                    }
                }));

                Audit::record($project->organization_id, 'project.tasks_imported', $project, [
                    'file' => $import->original_name,
                    'tasks' => count($checked['tasks']),
                ], $project->name, $project->id);
            });

            $import->forceFill([
                'status' => 'done',
                'created_tasks' => count($checked['tasks']),
                'result' => ['notes' => array_slice($checked['notes'], 0, 200, true), 'labels' => $newLabels],
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            report($e);
            $import->forceFill(['status' => 'failed', 'result' => ['errors' => [0 => [__('The import stopped on an unexpected error. Nothing was added.')]]], 'finished_at' => now()])->save();
        } finally {
            Storage::disk((string) config('tracker.attachments_disk'))->delete($import->path);
        }
    }

    public static function status(string $value): TaskStatus
    {
        $value = mb_strtolower(trim($value));

        return match (true) {
            in_array($value, self::DONE, true) => TaskStatus::Done,
            in_array($value, self::IN_PROGRESS, true) => TaskStatus::InProgress,
            default => TaskStatus::tryFrom($value) ?? TaskStatus::Todo,
        };
    }

    public static function priority(string $value): TaskPriority
    {
        $value = mb_strtolower(trim($value));

        return match (true) {
            in_array($value, ['highest', 'high', 'urgent', 'critical', 'blocker', 'p1', '1'], true) => TaskPriority::High,
            in_array($value, ['lowest', 'low', 'trivial', 'minor', 'p4', 'p5', '4', '5'], true) => TaskPriority::Low,
            default => TaskPriority::Medium,
        };
    }

    /**
     * A date as Y-m-d, or null if it cannot be read. Numbers with slashes or
     * dots are read in the order the person chose (day first in Ethiopia and
     * Europe, month first in the US); 2027-01-04 and "4 Jan 2027" always work.
     */
    public static function date(string $value, string $order = 'dmy'): ?string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.](\d{1,2})[/.](\d{2,4})\b#', $value, $m)) {
            [$a, $b, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            [$d, $mo] = $order === 'mdy' ? [$b, $a] : [$a, $b];
            $y += $y < 100 ? 2000 : 0;
        } else {
            try {
                // "4 Jan 2027", "Jan 4, 2027", Jira's "04/Jan/27 9:00 AM".
                $date = CarbonImmutable::parse(str_replace('/', ' ', $value));

                return $date->year >= 1900 && $date->year <= 2200 ? $date->toDateString() : null;
            } catch (Throwable) {
                return null;
            }
        }

        return checkdate($mo, $d, $y) && $y >= 1900 && $y <= 2200 ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
}
