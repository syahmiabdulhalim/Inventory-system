<?php

namespace App\Models\Purchasing;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A supplier's invoice or delivery order (photo or PDF), on the private disk. */
class PurchaseOrderFile extends Model
{
    public const MAX = 30;

    protected $fillable = ['purchase_order_id', 'user_id', 'path', 'name', 'mime', 'size'];

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
