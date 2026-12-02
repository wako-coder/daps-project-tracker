<?php

namespace App\Support\Projects;

use App\Models\Automation;
use App\Models\BudgetCategory;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Label;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Models\Task;
use App\Models\User;
use App\Support\Audit;
use App\Support\Budget\Budget;
use App\Support\Tasks\Dependencies;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Project templates: saving a project's shape, and making a new project from it.
 *
 * A template holds milestones, tasks with subtasks and dependencies, labels,
 * the project's own task fields and their values, automations, and how the
 * budget is split across categories (as shares, so a new project keeps the
 * total it is given). Dates are days from the project's start. People are
 * not kept: tasks start unassigned, and automations that assign are left out.
 *
 * Built-in templates come from config/templates.php; their texts may be
 * given per language, as ['en' => ..., 'am' => ..., 'om' => ...].
 */
class Templates
{
    public const VERSION = 1;

    /** Most tasks a template can hold. */
    public const TASK_LIMIT = 500;

    /** The templates a new project can start from: the organization's, then the built-in ones. @return Collection<string, array{name: string, description: ?string, payload: array}> */
    public static function choices(): Collection
    {
        $own = ProjectTemplate::orderBy('name')->get()->toBase()->mapWithKeys(fn (ProjectTemplate $t) => [
            'org:'.$t->id => ['name' => $t->name, 'description' => $t->description, 'payload' => $t->payload],
        ]);

        $builtIn = collect(config('templates', []))->mapWithKeys(fn (array $t, string $key) => [
            'builtin:'.$key => ['name' => self::text($t['name']), 'description' => self::text($t['description'] ?? null), 'payload' => $t['payload']],
        ]);

        return $own->merge($builtIn);
    }

    /** A text that may be given per language. */
    public static function text(mixed $value): ?string
    {
        return is_array($value) ? ($value[app()->getLocale()] ?? $value['en'] ?? reset($value)) : $value;
    }

    /** The shape of a project, for saving as a template. @return array<string, mixed> */
    public static function capture(Project $project): array
    {
        $tasks = $project->tasks()->orderByRaw('parent_id IS NOT NULL')->orderBy('number')->limit(self::TASK_LIMIT)->get();
        $milestones = $project->milestones()->get();
        $dates = $tasks->flatMap(fn (Task $t) => [$t->start_date, $t->due_date])->merge($milestones->pluck('due_date'))->filter();
        $start = CarbonImmutable::parse($project->start_date ?? $dates->min() ?? today());
        $offset = fn ($date) => $date === null ? null : (int) $start->diffInDays(CarbonImmutable::parse($date), false);

        $fields = CustomField::where('project_id', $project->id)->orderBy('position')->get();
        $allFields = CustomField::forProject($project)->get()->keyBy('id');
        $values = CustomFieldValue::whereIn('task_id', $tasks->modelKeys())->get()->groupBy('task_id');
        $labels = DB::table('label_task')->join('labels', 'labels.id', '=', 'label_task.label_id')
            ->whereIn('label_task.task_id', $tasks->modelKeys())->get(['label_task.task_id', 'labels.name', 'labels.color']);

        $total = (int) $project->budget_santim;
        $lines = $project->budgetLines()->with('category')->get();

        return [
            'version' => self::VERSION,
            'milestones' => $milestones->map(fn ($m) => ['key' => 'm'.$m->id, 'name' => $m->name, 'due' => $offset($m->due_date)])->values()->all(),
            'labels' => $labels->unique('name')->map(fn ($l) => ['name' => $l->name, 'color' => $l->color])->values()->all(),
            'fields' => $fields->map(fn (CustomField $f) => $f->only(['name', 'type', 'options', 'required', 'show_in_list']))->all(),
            'tasks' => $tasks->map(fn (Task $t) => [
                'key' => 't'.$t->id,
                'parent' => $t->parent_id ? 't'.$t->parent_id : null,
                'title' => $t->title,
                'description' => $t->description,
                'priority' => $t->priority->value,
                'cost' => (int) $t->estimated_cost_santim,
                'start' => $offset($t->start_date),
                'due' => $offset($t->due_date),
                'milestone' => $t->milestone_id ? 'm'.$t->milestone_id : null,
                'labels' => $labels->where('task_id', $t->id)->pluck('name')->values()->all(),
                'fields' => collect($values->get($t->id, []))->mapWithKeys(fn ($v) => [$allFields[$v->custom_field_id]->name ?? '' => $v->value])->except([''])->all(),
            ])->values()->all(),
            'dependencies' => DB::table('task_dependencies')->whereIn('task_id', $tasks->modelKeys())
                ->get(['task_id', 'depends_on_id'])->map(fn ($d) => ['t'.$d->task_id, 't'.$d->depends_on_id])->all(),
            // Shares of the total in hundredths of a percent.
            'budget' => $total <= 0 ? [] : $lines->map(fn ($l) => ['category' => $l->category->name, 'share' => intdiv($l->amount_santim * 10000 + intdiv($total, 2), $total)])->values()->all(),
            'automations' => $project->automations()->where('action', '!=', 'assign')->get()->map(fn (Automation $a) => [
                'trigger' => $a->trigger,
                'action' => $a->action,
                'value' => $a->action === 'label' ? Label::find((int) $a->action_value)?->name : $a->action_value,
            ])->filter(fn ($a) => $a['value'] !== null)->values()->all(),
        ];
    }

    /** Fill a new, empty project from a template. Call inside the transaction that created it. */
    public static function apply(Project $project, array $payload, string $templateName, ?User $by = null): void
    {
        $start = CarbonImmutable::parse($project->start_date ?? today());
        $date = fn (?int $days) => $days === null ? null : $start->addDays($days);
        $text = fn ($value) => self::text($value);
        $organization = $project->organization;

        $labels = [];
        foreach ($payload['labels'] ?? [] as $label) {
            $name = $text($label['name']);
            $labels[$name] = $organization->labels()->where('name', $name)->first()
                ?? $organization->labels()->create(['name' => $name, 'color' => $label['color'] ?? '#6b7280']);
        }
        $labelId = fn (string $name) => ($labels[$name] ??= $organization->labels()->where('name', $name)->first())?->id;

        $fields = CustomField::forProject($project)->get()->keyBy(fn (CustomField $f) => mb_strtolower($f->name));
        foreach ($payload['fields'] ?? [] as $i => $definition) {
            $name = $text($definition['name']);
            if (! $fields->has(mb_strtolower($name))) {
                $field = new CustomField(['name' => $name, 'type' => $definition['type'], 'options' => $definition['options'] ?? null, 'required' => $definition['required'] ?? false, 'show_in_list' => $definition['show_in_list'] ?? false, 'position' => $i + 1]);
                $field->organization_id = $project->organization_id;
                $field->project_id = $project->id;
                $field->save();
                $fields[mb_strtolower($name)] = $field;
            }
        }

        $milestones = [];
        foreach ($payload['milestones'] ?? [] as $i => $milestone) {
            $milestones[$milestone['key']] = $project->milestones()->create(['name' => $text($milestone['name']), 'due_date' => $date($milestone['due'] ?? null), 'position' => $i + 1]);
        }

        $tasks = [];
        foreach (array_slice($payload['tasks'] ?? [], 0, self::TASK_LIMIT) as $t) {
            $due = $date($t['due'] ?? null);
            $startDate = $date($t['start'] ?? null);
            $task = $project->tasks()->make([
                'title' => $text($t['title']),
                'description' => $text($t['description'] ?? null),
                'priority' => $t['priority'] ?? 'medium',
                'status' => 'todo',
                'estimated_cost_santim' => (int) ($t['cost'] ?? 0),
                'start_date' => $startDate !== null && $due !== null && $startDate->gt($due) ? $due : $startDate,
                'due_date' => $due,
                'milestone_id' => isset($t['milestone']) ? ($milestones[$t['milestone']]->id ?? null) : null,
            ]);
            $task->parent_id = isset($t['parent']) ? ($tasks[$t['parent']]->id ?? null) : null;
            $task->save();
            $tasks[$t['key']] = $task;

            $ids = array_filter(array_map(fn ($name) => $labelId($text($name)), $t['labels'] ?? []));
            if ($ids !== []) {
                $task->labels()->attach(array_values(array_unique($ids)));
            }

            foreach ($t['fields'] ?? [] as $name => $value) {
                $field = $fields->get(mb_strtolower((string) $name));
                if ($field !== null && $value !== null && $value !== '') {
                    CustomFieldValue::create(['task_id' => $task->id, 'custom_field_id' => $field->id, 'value' => (string) $text($value)]);
                }
            }
        }

        foreach ($payload['dependencies'] ?? [] as [$taskKey, $prerequisiteKey]) {
            if (isset($tasks[$taskKey], $tasks[$prerequisiteKey])) {
                Dependencies::add($tasks[$taskKey], $tasks[$prerequisiteKey]);
            }
        }

        foreach ($payload['automations'] ?? [] as $a) {
            $value = $a['action'] === 'label' ? $labelId($text($a['value'])) : $a['value'];
            if ($value !== null) {
                $rule = $project->automations()->make(['trigger' => $a['trigger'], 'action' => $a['action'], 'action_value' => (string) $value]);
                $rule->created_by = $by?->id;
                $rule->save();
            }
        }

        self::splitBudget($project, $payload['budget'] ?? [], $templateName, $by);

        Audit::record($project->organization_id, 'project.created_from_template', $project, ['template' => $templateName, 'tasks' => count($tasks)], $project->name, $project->id);
    }

    /** Divide the project's total across categories by the template's shares; whatever is left over goes to the largest. */
    private static function splitBudget(Project $project, array $shares, string $templateName, ?User $by): void
    {
        $total = (int) $project->budget_santim;

        if ($total <= 0 || $shares === []) {
            return;
        }

        $amounts = [];
        foreach ($shares as $share) {
            $name = self::text($share['category']);
            $category = BudgetCategory::where('name', $name)->first()
                ?? $project->organization->budgetCategories()->create(['name' => $name, 'position' => (int) BudgetCategory::max('position') + 1]);
            $amounts[$category->id] = ($amounts[$category->id] ?? 0) + intdiv($total * (int) $share['share'], 10000);
        }

        if (array_sum($amounts) !== $total) {
            $largest = array_search(max($amounts), $amounts, true);
            $amounts[$largest] += $total - array_sum($amounts);
        }

        Budget::revise($project, $amounts, __('Split as in the template :name', ['name' => $templateName]), $by);
    }
}
