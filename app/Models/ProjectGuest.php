<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone outside the organization who follows one project. See App\Support\Projects\GuestAccess. */
class ProjectGuest extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['can_comment'];

    protected function casts(): array
    {
        return ['can_comment' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
