<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Model;

/** A project saved as a template. See App\Support\Projects\Templates. */
class ProjectTemplate extends Model
{
    use BelongsToOrganization, RecordsAudit;

    // organization_id and created_by are never taken from input.
    protected $fillable = ['name', 'description', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
