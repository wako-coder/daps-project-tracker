<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Model;

/** A project's planned dates as they were when saved. */
class ScheduleBaseline extends Model
{
    use BelongsToOrganization, RecordsAudit;

    protected $fillable = ['name'];

    protected function casts(): array
    {
        return ['dates' => 'array', 'finish_on' => 'immutable_date'];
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
