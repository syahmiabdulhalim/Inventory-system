<?php

namespace App\Models\Stock;

use App\Models\Branches\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTake extends Model
{
    public const STATUSES = ['counting' => 'Counting', 'applied' => 'Applied', 'cancelled' => 'Cancelled'];

    protected $fillable = ['branch_id', 'user_id', 'applied_by', 'status', 'note', 'applied_at', 'cycle'];

    protected $casts = ['applied_at' => 'datetime', 'cycle' => 'boolean'];

    /** "ST-000007", printed in each stock movement it makes. */
    public function number(): string
    {
        return 'ST-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** People kept to their own branch see only its counts. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when(! $user->seesAllBranches(), fn ($query) => $query->where('branch_id', $user->branch_id ?? 0));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockTakeLine::class);
    }
}
