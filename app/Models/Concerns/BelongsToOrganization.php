<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\TenantScope;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every model whose table has an organization_id column.
 *
 *  - Queries are limited to the current organization (TenantScope).
 *  - New rows get their organization_id from their parent (see
 *    organizationIdFromParent) or from the current tenant, never from input.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (self $model) {
            $model->organization_id ??= $model->organizationIdFromParent() ?? Tenant::id();
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Override where the organization comes from a parent row, e.g. a task's project. */
    protected function organizationIdFromParent(): ?int
    {
        return null;
    }
}
