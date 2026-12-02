<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BudgetCategory extends Model
{
    use BelongsToOrganization;

    public const DEFAULTS = ['Labour', 'Materials', 'Equipment', 'Subcontractors', 'Transport', 'Permits and fees', 'Other'];

    /** Where a budget lands when it is given as one total rather than by category. */
    public const UNALLOCATED = 'Other';

    // organization_id is set only by creating through $organization->budgetCategories().
    protected $fillable = ['name', 'position', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** "Other" is where totals land, so it can be neither renamed nor archived. */
    public function isUnallocated(): bool
    {
        return $this->name === self::UNALLOCATED;
    }

    /** The standard list every new organization starts with. */
    public static function createDefaultsFor(Organization $organization): void
    {
        foreach (self::DEFAULTS as $position => $name) {
            $organization->budgetCategories()->firstOrCreate(['name' => $name], ['position' => $position]);
        }
    }
}
