<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use App\Support\Tasks\Automations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One rule of a project: when a task does X, do Y to it. Run by App\Support\Tasks\Automations. */
class Automation extends Model
{
    use BelongsToOrganization, RecordsAudit;

    // project_id, organization_id, created_by and the run counters are never taken from input.
    protected $fillable = ['trigger', 'action', 'action_value', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'runs' => 'integer', 'last_run_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** The rule as a sentence, e.g. "When a task is marked done, set its priority to Low". */
    public function describe(): string
    {
        return Automations::describe($this);
    }

    public function auditLabel(): string
    {
        return $this->describe();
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
