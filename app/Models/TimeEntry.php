<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Time someone spent on a project, priced at their hourly rate when it was logged. */
class TimeEntry extends Model
{
    use BelongsToOrganization;

    // Everything is set by TimeController; nothing is taken from input as is.
    protected $guarded = [];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'minutes' => 'integer', 'hourly_rate_santim' => 'integer', 'cost_santim' => 'integer'];
    }

    /** "1:30" for 90 minutes. */
    public static function hours(int $minutes): string
    {
        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    /** The cost of $minutes at $rate santim an hour, rounded to the nearest santim. */
    public static function cost(int $minutes, int $rate): int
    {
        return intdiv($minutes * $rate + 30, 60);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    protected function organizationIdFromParent(): ?int
    {
        return $this->project?->organization_id;
    }
}
