<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Logs adding, changing and removing the model. The model lists the fields worth logging in
 * auditFields() and names itself in auditName(); secrets never go in.
 */
trait Audited
{
    public static function bootAudited(): void
    {
        $kind = fn (Model $model) => strtolower(class_basename($model));
        static::created(fn (Model $model) => AuditLog::record($kind($model).'.created', $model->auditName(), [], $model));
        static::updated(function (Model $model) use ($kind) {
            $changes = collect($model->auditFields())->filter(fn ($field) => $model->wasChanged($field))
                ->mapWithKeys(fn ($field) => [$field => [$model->getOriginal($field), $model->getAttribute($field)]])
                ->map(fn ($pair) => array_map(fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i') : $value, $pair))
                ->all();
            if ($changes) {
                AuditLog::record($kind($model).'.updated', $model->auditName(), $changes, $model);
            }
        });
        static::deleted(fn (Model $model) => AuditLog::record($kind($model).'.deleted', $model->auditName(), [], $model));
    }
}
