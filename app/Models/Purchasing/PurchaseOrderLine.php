<?php

namespace App\Models\Purchasing;

use App\Models\Products\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'quantity', 'received', 'unit_cost'];

    protected $casts = ['unit_cost' => 'decimal:2'];

    public function remaining(): int
    {
        return max(0, $this->quantity - $this->received);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
