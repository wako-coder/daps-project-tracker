<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Records that a "budget x% used" alert went out, so it is sent once per budget revision. */
class BudgetAlert extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['triggered_at' => 'datetime'];
    }
}
