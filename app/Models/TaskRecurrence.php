<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A task that repeats. Occurrences are made by App\Support\Tasks\Recurrences. */
class TaskRecurrence extends Model
{
    use BelongsToOrganization, RecordsAudit;

    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    // organization_id, project_id, task_id and created_by are never taken from input.
    protected $fillable = ['frequency', 'interval', 'next_due_on', 'ends_on', 'active'];

    protected function casts(): array
    {
        return ['interval' => 'integer', 'next_due_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'active' => 'boolean'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** The due date after the given one. A monthly repeat on the 31st falls on the last day of shorter months. */
    public function after(CarbonImmutable $date, ?int $anchorDay = null): CarbonImmutable
    {
        return match ($this->frequency) {
            'daily' => $date->addDays($this->interval),
            'weekly' => $date->addWeeks($this->interval),
            'monthly' => $this->monthly($date, $anchorDay ?? $date->day),
        };
    }

    private function monthly(CarbonImmutable $date, int $day): CarbonImmutable
    {
        $month = $date->startOfMonth()->addMonthsNoOverflow($this->interval);

        return $month->setDay(min($day, $month->daysInMonth));
    }

    /** E.g. "Every 2 weeks". */
    public function describe(): string
    {
        return match ($this->frequency) {
            'daily' => trans_choice('{1} Every day|[2,*] Every :count days', $this->interval),
            'weekly' => trans_choice('{1} Every week|[2,*] Every :count weeks', $this->interval),
            'monthly' => trans_choice('{1} Every month|[2,*] Every :count months', $this->interval),
        };
    }

    public function auditLabel(): string
    {
        return (string) $this->task?->title;
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }
}
