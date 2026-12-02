<?php

namespace App\Models\Scopes;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Limits every query on a tenant model to the current organization, when one is set. */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (Tenant::id() !== null) {
            $builder->where($model->qualifyColumn('organization_id'), Tenant::id());
        }
    }
}
