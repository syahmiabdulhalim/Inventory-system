<?php

namespace App\Models\Stock;

use App\Models\Products\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    /** Reasons people can choose. */
    public const REASONS = [
        'received' => 'Received',
        'sold' => 'Sold',
        'damaged' => 'Damaged or lost',
        'count' => 'Stock count',
    ];

    protected $fillable = ['user_id', 'reason', 'change', 'quantity_after', 'note'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::REASONS[$this->reason]
            ?? ['opening' => 'Opening stock', 'existing' => 'Stock when history began'][$this->reason];
    }
}
