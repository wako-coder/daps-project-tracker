<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An invitation to follow one project as a guest. Only the hash of its token is stored. */
class GuestInvitation extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['email', 'can_comment'];

    protected function casts(): array
    {
        return ['can_comment' => 'boolean', 'expires_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
