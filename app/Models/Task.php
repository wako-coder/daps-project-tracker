<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use App\Support\Tasks\Automations;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToOrganization, HasFactory, RecordsAudit;

    // project_id and organization_id are deliberately not fillable: a task's
    // project is set only by creating it through $project->tasks(), and its
    // organization is copied from that project.
    protected $fillable = ['title', 'estimated_cost_santim', 'status', 'priority', 'description', 'assignee_id', 'start_date', 'due_date', 'milestone_id', 'position', 'estimate_minutes'];

    protected $attributes = ['status' => 'todo', 'priority' => 'medium'];

    protected function casts(): array
    {
        return [
            'estimated_cost_santim' => 'integer',
            'estimate_minutes' => 'integer',
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'start_date' => 'date',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $task) {
            $task->created_by ??= auth()->id();

            // One level of subtasks only.
            if ($task->parent_id !== null && self::whereKey($task->parent_id)->whereNotNull('parent_id')->exists()) {
                throw new \LogicException('A subtask cannot have subtasks of its own.');
            }

            // Take the project's next number. The UPDATE locks the project row,
            // so two tasks created at the same moment never get the same number.
            $task->number = DB::scalar('UPDATE projects SET next_task_number = next_task_number + 1 WHERE id = ? RETURNING next_task_number - 1', [$task->project_id]);
            $task->position = $task->position ?: $task->number;
        });

        static::saving(function (self $task) {
            if ($task->isDirty('status')) {
                $task->completed_at = $task->status === TaskStatus::Done ? now() : null;
            }
        });

        // The project's "when this happens, do that" rules.
        static::created(fn (self $task) => Automations::run($task, created: true));
        static::updated(fn (self $task) => Automations::run($task));
    }

    /** The task's reference as people say it, e.g. "BOR-12". */
    public function reference(): string
    {
        return $this->project->code.'-'.$this->number;
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null && $this->status !== TaskStatus::Done && $this->due_date->isBefore(today());
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('number');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class)->using(LabelTask::class)->orderBy('name');
    }

    /** The tasks this one waits for. Changed only through App\Support\Tasks\Dependencies. */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'task_dependencies', 'task_id', 'depends_on_id');
    }

    /** The tasks waiting for this one. */
    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'task_dependencies', 'depends_on_id', 'task_id');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->oldest();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function auditLabel(): string
    {
        return (string) $this->title;
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    protected function organizationIdFromParent(): ?int
    {
        return $this->project?->organization_id;
    }
}
