<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedFilter extends Model
{
    use BelongsToOrganization;

    // user_id and organization_id are never taken from input.
    protected $fillable = ['name', 'scope', 'query', 'is_shared'];

    protected function casts(): array
    {
        return ['query' => 'array', 'is_shared' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
