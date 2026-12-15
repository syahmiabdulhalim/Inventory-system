<?php

namespace App\Models\Purchasing;

use App\Models\Branches\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    /** status => [label, still expecting goods?] */
    public const STATUSES = [
        'draft' => ['Draft', false],
        'ordered' => ['Ordered', true],
        'partial' => ['Part received', true],
        'received' => ['Received', false],
        'closed' => ['Closed short', false],
        'cancelled' => ['Cancelled', false],
    ];

    protected $fillable = ['supplier_id', 'branch_id', 'user_id', 'status', 'expected_on', 'note', 'ordered_at', 'received_at'];

    protected $casts = ['expected_on' => 'date', 'ordered_at' => 'datetime', 'received_at' => 'datetime'];

    /** "PO-000042": short enough to say on the phone, the same everywhere. */
    public function number(): string
    {
        return 'PO-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0];
    }

    /** Ordered and not all here yet. */
    public function isOpen(): bool
    {
        return self::STATUSES[$this->status][1];
    }

    public function isLate(): bool
    {
        // Compared as dates in the shop's time zone, not as UTC midnights.
        return $this->isOpen() && $this->expected_on && $this->expected_on->toDateString() < today(config('app.shop_timezone'))->toDateString();
    }

    public function total(): float
    {
        return (float) $this->lines->sum(fn ($line) => $line->quantity * $line->unit_cost);
    }

    /** What a person may see: staff only their own branch's orders. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when(! $user->hasAnyRole(['admin', 'manager']), fn ($query) => $query->where('branch_id', $user->branch_id ?? 0));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }
}
