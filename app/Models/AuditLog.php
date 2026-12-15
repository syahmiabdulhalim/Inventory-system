<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change worth knowing about later: who, what, when, from where. Written only, never edited. */
class AuditLog extends Model
{
    /** Kept this long, then removed by the daily clean-up. */
    public const KEEP_DAYS = 730;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'subject', 'changes', 'ip'];

    protected $casts = ['changes' => 'array'];

    /** @param  array<string, array{0: mixed, 1: mixed}>  $changes  field => [before, after] */
    public static function record(string $action, ?string $subject = null, array $changes = [], ?Model $model = null, ?User $by = null): self
    {
        $request = app()->runningInConsole() ? null : request();

        return self::create([
            'user_id' => ($by ?? $request?->user())?->id,
            'action' => $action,
            'subject_type' => $model ? class_basename($model) : null,
            'subject_id' => $model?->getKey(),
            'subject' => $subject === null ? null : mb_substr($subject, 0, 191),
            'changes' => $changes ?: null,
            'ip' => $request?->ip(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
