<?php

namespace App\Models;

use App\Enums\ExpenseStatus;
use App\Enums\ProjectStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use App\Support\Budget\Budget;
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
            'calendar_token' => 'encrypted',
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

        // The budget lines always add up to the total. A total given directly
        // (the project form, a factory, the seeder) becomes revision 1 on
        // creation, and afterwards a revision that adjusts the "Other" category.
        static::created(fn (self $project) => Budget::setTotal($project, (int) $project->budget_santim, 'Initial budget', auth()->user()));

        static::updated(function (self $project) {
            if ($project->wasChanged('budget_santim') && ! Budget::isWriting()) {
                Budget::setTotal($project, (int) $project->budget_santim, null, auth()->user());
            }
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

    public function budgetLines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(BudgetRevision::class)->orderByDesc('version');
    }

    public function automations(): HasMany
    {
        return $this->hasMany(Automation::class)->orderBy('id');
    }

    public function risks(): HasMany
    {
        return $this->hasMany(Risk::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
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
     * Adds the money totals, computed in SQL:
     *  - spent_santim:     approved and paid expenses (money really spent)
     *  - pending_santim:   expenses waiting for approval
     *  - committed_santim: estimated cost of every task (the plan)
     */
    public function scopeWithCostTotals(Builder $query): void
    {
        $query
            ->withSum(['expenses as spent_santim' => fn (Builder $expenses) => $expenses->whereIn('status', ExpenseStatus::spentValues())], 'amount_santim')
            ->withSum(['expenses as pending_santim' => fn (Builder $expenses) => $expenses->where('status', ExpenseStatus::Submitted->value)], 'amount_santim')
            ->withSum('tasks as committed_santim', 'estimated_cost_santim');
    }

    public function pending(): int
    {
        return (int) $this->pending_santim;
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
