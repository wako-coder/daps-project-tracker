<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One filled-in intake form, and the task it made. */
class IntakeSubmission extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'submitter_name', 'submitter_email', 'ip'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
