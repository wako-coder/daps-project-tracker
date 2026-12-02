<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A public form that creates tasks in a project. */
class IntakeForm extends Model
{
    use BelongsToOrganization, RecordsAudit;

    // organization_id, project_id, token and created_by are never taken from input.
    protected $fillable = ['title', 'intro', 'field_ids', 'ask_contact', 'priority', 'default_assignee_id', 'default_label_id', 'confirmation', 'active'];

    protected function casts(): array
    {
        return ['field_ids' => 'array', 'ask_contact' => 'boolean', 'active' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(IntakeSubmission::class);
    }

    public function auditLabel(): string
    {
        return (string) $this->title;
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }
}
