<?php

namespace App\Models\Products;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One more photo of a product, on the public disk like the main photo. */
class ProductPhoto extends Model
{
    public const MAX = 8;

    protected $fillable = ['product_id', 'path', 'position'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
