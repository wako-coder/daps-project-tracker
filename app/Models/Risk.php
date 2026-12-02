<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of a project's register: a risk (might happen) or an issue (is happening). */
class Risk extends Model
{
    use BelongsToOrganization, RecordsAudit;

    // project_id, organization_id and created_by are never taken from input.
    protected $fillable = ['kind', 'title', 'description', 'likelihood', 'impact', 'status', 'response', 'owner_id', 'review_date'];

    protected function casts(): array
    {
        return ['likelihood' => 'integer', 'impact' => 'integer', 'review_date' => 'date', 'closed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $risk) {
            if ($risk->kind === 'issue') {
                $risk->likelihood = 5;
            }

            if ($risk->isDirty('status')) {
                $risk->closed_at = $risk->status === 'closed' ? now() : null;
            }
        });
    }

    /** Likelihood times impact: 1 to 25. */
    public function score(): int
    {
        return $this->likelihood * $this->impact;
    }

    /** high (15 and over), medium (8 to 14) or low. */
    public function level(): string
    {
        return match (true) {
            $this->score() >= 15 => 'high',
            $this->score() >= 8 => 'medium',
            default => 'low',
        };
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function auditLabel(): string
    {
        return (string) $this->title;
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    protected function organizationIdFromParent(): ?int
    {
        return $this->project?->organization_id;
    }
}
