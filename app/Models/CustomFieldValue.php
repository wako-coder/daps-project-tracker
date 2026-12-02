<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** One task's value of one custom field, stored as text. */
class CustomFieldValue extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = ['task_id', 'custom_field_id', 'value'];

    protected function organizationIdFromParent(): ?int
    {
        return Task::whereKey($this->task_id)->value('organization_id');
    }
}
