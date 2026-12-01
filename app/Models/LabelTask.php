<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * The link between a task and a label. It carries the organization, which
 * row-level security checks, and takes it from the task so no caller has to
 * (or can) supply it.
 */
class LabelTask extends Pivot
{
    protected $table = 'label_task';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (self $link) {
            $link->organization_id = Task::whereKey($link->task_id)->value('organization_id');
        });
    }
}
