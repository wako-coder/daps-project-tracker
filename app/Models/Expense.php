<?php

namespace App\Models;

use App\Enums\ExpenseStatus;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Money spent on a project. Its status changes only through the classes in
 * App\Actions\Expenses, which hold the rules (who may approve, what may still
 * be edited) and write the audit log.
 */
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use BelongsToOrganization, HasFactory;

    // What the person entering an expense may set. Status, people and times are set by the actions.
    protected $fillable = ['task_id', 'budget_category_id', 'amount_santim', 'spent_on', 'vendor', 'reference_no', 'description'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'amount_santim' => 'integer',
            'spent_on' => 'date',
            'status' => ExpenseStatus::class,
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** Approved and paid: the expenses that count against the budget. */
    public function scopeSpent(Builder $query): void
    {
        $query->whereIn('status', ExpenseStatus::spentValues());
    }

    public function isCorrection(): bool
    {
        return $this->corrects_id !== null;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class, 'budget_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The earlier expense this entry adjusts, when it is a correction. */
    public function corrects(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrects_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(self::class, 'corrects_id');
    }

    /** Receipts. */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    protected function organizationIdFromParent(): ?int
    {
        return $this->project?->organization_id;
    }
}
