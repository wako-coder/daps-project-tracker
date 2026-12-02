<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** An organization's identity provider. See App\Support\Auth\SingleSignOn. */
class SsoConnection extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['issuer', 'client_id', 'client_secret', 'default_role', 'enforce', 'active'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => 'encrypted', 'enforce' => 'boolean', 'active' => 'boolean'];
    }
}
