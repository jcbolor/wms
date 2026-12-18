<?php

namespace App\Models\Concerns;

use App\Support\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes every create, change and delete of the model to the audit log.
 *
 * Hidden attributes (passwords, tokens) and timestamps are never recorded.
 * A model can leave out more columns by listing them in `$auditExclude`.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            $model->writeAudit('created', [], $model->auditableValues($model->getAttributes()));
        });

        static::updated(function (Model $model): void {
            $changes = $model->auditableValues($model->getChanges());

            if ($changes === []) {
                return;
            }

            $model->writeAudit('updated', array_intersect_key($model->getRawOriginal(), $changes), $changes);
        });

        static::deleted(function (Model $model): void {
            $model->writeAudit('deleted', $model->auditableValues($model->getAttributes()), []);
        });
    }

    /**
     * Record a change that model events do not see, such as a pivot sync.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function writeAudit(string $action, array $oldValues, array $newValues): void
    {
        app(AuditLogger::class)->record(
            event: $this->getMorphClass().'.'.$action,
            customerId: $this->auditCustomerId(),
            subject: $this,
            oldValues: $oldValues,
            newValues: $newValues,
        );
    }

    /**
     * The customer whose audit log this model's events belong in.
     */
    protected function auditCustomerId(): int
    {
        return (int) $this->customer_id;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function auditableValues(array $values): array
    {
        $excluded = [
            ...$this->getHidden(),
            ...(property_exists($this, 'auditExclude') ? $this->auditExclude : []),
            $this->getCreatedAtColumn(),
            $this->getUpdatedAtColumn(),
        ];

        return array_diff_key($values, array_flip(array_filter($excluded)));
    }
}
