<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A task field a team defined for itself. Values are checked and saved by App\Support\Tasks\CustomFields. */
class CustomField extends Model
{
    use BelongsToOrganization, RecordsAudit;

    public const TYPES = ['text', 'number', 'date', 'select', 'checkbox'];

    // organization_id and project_id are never taken from input.
    protected $fillable = ['name', 'type', 'options', 'required', 'show_in_list', 'position'];

    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean', 'show_in_list' => 'boolean', 'position' => 'integer'];
    }

    /** The fields a project's tasks have: its own and the organization's. */
    public function scopeForProject(Builder $query, Project $project): void
    {
        $query->where(fn ($q) => $q->where('project_id', $project->getKey())->orWhereNull('project_id'))
            ->orderBy('position')->orderBy('id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }
}
