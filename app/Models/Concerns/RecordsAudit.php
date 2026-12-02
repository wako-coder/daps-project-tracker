<?php

namespace App\Models\Concerns;

use App\Support\Audit;

/**
 * Writes an audit entry whenever the model is created, changed or deleted.
 * For tenant models whose every change matters (projects, tasks).
 */
trait RecordsAudit
{
    public static function bootRecordsAudit(): void
    {
        static::created(fn (self $model) => Audit::record($model->organization_id, $model->auditName().'.created', $model, [], $model->auditLabel(), $model->auditProjectId()));

        static::updating(function (self $model) {
            $changes = Audit::dirty($model);

            if ($changes !== []) {
                Audit::record($model->organization_id, $model->auditName().'.updated', $model, $changes, $model->auditLabel(), $model->auditProjectId());
            }
        });

        static::deleted(fn (self $model) => Audit::record($model->organization_id, $model->auditName().'.deleted', $model, [], $model->auditLabel(), $model->auditProjectId()));
    }

    abstract public function auditLabel(): string;

    public function auditName(): string
    {
        return str(class_basename($this))->snake()->toString();
    }

    public function auditProjectId(): ?int
    {
        return null;
    }
}
