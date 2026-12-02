<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A check-in on a goal: where it stands and a short note. */
class GoalUpdate extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = ['value', 'status', 'note'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function organizationIdFromParent(): ?int
    {
        return Goal::whereKey($this->goal_id)->value('organization_id');
    }
}
