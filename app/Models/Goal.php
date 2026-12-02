<?php

namespace App\Models;

use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Something the organization wants to reach in a period. */
class Goal extends Model
{
    use BelongsToOrganization, RecordsAudit;

    public const STATUSES = ['on_track', 'at_risk', 'off_track', 'done'];

    // organization_id and created_by are never taken from input.
    protected $fillable = ['title', 'description', 'owner_id', 'period_start', 'period_end', 'measure', 'unit', 'target', 'current', 'status'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'target' => 'integer', 'current' => 'integer'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(GoalUpdate::class)->latest('id');
    }

    /** Ids of the projects that serve this goal. @return list<int> */
    public function projectIds(): array
    {
        return DB::table('goal_project')->where('goal_id', $this->id)->pluck('project_id')->all();
    }

    /** Replace the linked projects. @param  list<int>  $ids  projects of this organization */
    public function syncProjects(array $ids): void
    {
        DB::table('goal_project')->where('goal_id', $this->id)->whereNotIn('project_id', $ids ?: [0])->delete();

        foreach (array_diff($ids, $this->projectIds()) as $projectId) {
            DB::table('goal_project')->insert(['organization_id' => $this->organization_id, 'goal_id' => $this->id, 'project_id' => $projectId]);
        }
    }

    /**
     * Progress from 0 to 100. For a goal measured by projects: the share of
     * their tasks that are done. For a number: current against target.
     */
    public function progress(): int
    {
        if ($this->measure === 'number') {
            return $this->target > 0 ? (int) max(0, min(100, intdiv($this->current * 100, $this->target))) : 0;
        }

        $counts = Task::whereIn('project_id', $this->projectIds() ?: [0])
            ->selectRaw('count(*) as total, count(*) filter (where status = ?) as done', [TaskStatus::Done->value])->toBase()->first();

        return $counts->total > 0 ? intdiv($counts->done * 100, $counts->total) : 0;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'on_track' => __('On track'),
            'at_risk' => __('At risk'),
            'off_track' => __('Off track'),
            default => __('Reached'),
        };
    }

    public function auditLabel(): string
    {
        return (string) $this->title;
    }
}
