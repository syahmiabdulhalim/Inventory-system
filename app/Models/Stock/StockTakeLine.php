<?php

namespace App\Models\Stock;

use App\Models\Products\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTakeLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'counted', 'expected', 'counted_by', 'counted_at'];

    protected $casts = ['counted_at' => 'datetime'];

    public function difference(): ?int
    {
        return $this->counted === null ? null : $this->counted - $this->expected;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }
}
