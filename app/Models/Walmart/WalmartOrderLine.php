<?php

namespace App\Models\Walmart;

use App\Models\Stock\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a Walmart order, kept so it is counted once. */
class WalmartOrderLine extends Model
{
    protected $fillable = ['purchase_order_id', 'line_number', 'sku', 'quantity', 'ordered_at', 'stock_movement_id', 'problem'];

    protected $casts = ['ordered_at' => 'datetime'];

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }
}
