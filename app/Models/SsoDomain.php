<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** An email domain an organization signs people in for, once proven with a DNS TXT record. */
class SsoDomain extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['domain'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    /** The TXT record that proves the domain. */
    public function record(): string
    {
        return 'project-tracker-verification='.$this->verification_token;
    }
}
