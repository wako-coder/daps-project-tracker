<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use BelongsToOrganization, HasFactory, RecordsAudit;

    // organization_id is deliberately not fillable: a project's tenant is set
    // only by creating it through $organization->projects().
    protected $fillable = ['name', 'description', 'budget_santim', 'code', 'status', 'start_date', 'end_date', 'manager_id', 'client_name'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'budget_santim' => 'integer',
            'status' => ProjectStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $project) {
            $project->code = $project->code ? Str::upper($project->code) : self::freeCode($project);
        });
    }

    /** A code made from the name's letters that no other project in the organization uses. */
    private static function freeCode(self $project): string
    {
        $base = Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($project->name)), 0, 3)) ?: 'PRJ';
        $taken = self::withoutGlobalScopes()->where('organization_id', $project->organization_id)->where('code', 'like', $base.'%')->pluck('code')->all();

        for ($code = $base, $n = 2; in_array($code, $taken, true); $n++) {
            $code = $base.$n;
        }

        return $code;
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('position')->orderBy('id');
    }

    public function isArchived(): bool
    {
        return $this->status === ProjectStatus::Archived;
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }

    public function auditProjectId(): ?int
    {
        return $this->getKey();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Adds two totals, computed in SQL:
     *  - spent_santim:     estimated cost of tasks that are done
     *  - committed_santim: estimated cost of every task
     */
    public function scopeWithCostTotals(Builder $query): void
    {
        $query
            ->withSum(['tasks as spent_santim' => fn (Builder $tasks) => $tasks->where('status', TaskStatus::Done->value)], 'estimated_cost_santim')
            ->withSum('tasks as committed_santim', 'estimated_cost_santim');
    }

    public function spent(): int
    {
        return (int) $this->spent_santim;
    }

    public function committed(): int
    {
        return (int) $this->committed_santim;
    }

    /** Share of the budget already spent, capped at 100 for the progress bar. */
    public function spentPercent(): int
    {
        if ($this->budget_santim <= 0) {
            return $this->spent() > 0 ? 100 : 0;
        }

        return (int) min(100, intdiv($this->spent() * 100, $this->budget_santim));
    }

    public function isOverBudget(): bool
    {
        return $this->committed() > $this->budget_santim;
    }
}
