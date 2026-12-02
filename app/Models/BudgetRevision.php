<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A project's budget as it stood after one change. Version 1 is the baseline. Never edited. */
class BudgetRevision extends Model
{
    use BelongsToOrganization;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['lines' => 'array', 'total_santim' => 'integer', 'version' => 'integer'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isBaseline(): bool
    {
        return $this->version === 1;
    }

    /**
     * The lines of this revision as budget category id => amount in santim.
     *
     * @return array<int, int>
     */
    public function amounts(): array
    {
        $amounts = [];

        foreach ($this->lines ?? [] as $line) {
            $amounts[(int) $line['category_id']] = (int) $line['amount_santim'];
        }

        return $amounts;
    }

    /**
     * What this revision changed compared with an earlier one, per category,
     * in the order of this revision's lines followed by the lines it dropped.
     * Category names are the ones recorded at the time.
     *
     * @return list<array{category_id: int, category: string, old: int, new: int, difference: int}>
     */
    public function differencesFrom(?self $earlier, bool $onlyChanged = true): array
    {
        $old = $earlier?->amounts() ?? [];
        $new = $this->amounts();
        $names = [];

        foreach ([...($this->lines ?? []), ...($earlier?->lines ?? [])] as $line) {
            $names[(int) $line['category_id']] ??= (string) $line['category'];
        }

        $rows = [];

        foreach ($names as $id => $name) {
            $before = $old[$id] ?? 0;
            $after = $new[$id] ?? 0;

            if ($onlyChanged && $before === $after) {
                continue;
            }

            $rows[] = ['category_id' => $id, 'category' => $name, 'old' => $before, 'new' => $after, 'difference' => $after - $before];
        }

        return $rows;
    }

    protected function organizationIdFromParent(): ?int
    {
        return $this->project?->organization_id;
    }
}
