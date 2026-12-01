<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToOrganization, HasFactory, RecordsAudit;

    // project_id and organization_id are deliberately not fillable: a task's
    // project is set only by creating it through $project->tasks(), and its
    // organization is copied from that project.
    protected $fillable = ['title', 'estimated_cost_santim', 'status', 'priority'];

    protected $attributes = ['status' => 'todo', 'priority' => 'medium'];

    protected function casts(): array
    {
        return [
            'estimated_cost_santim' => 'integer',
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
        ];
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
