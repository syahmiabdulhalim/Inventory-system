<?php

namespace App\Models\Channels;

use App\Models\Products\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One product's listing on a marketplace: item_id, plus variant_id (Shopee model, Lazada SkuId). */
class ChannelListing extends Model
{
    protected $guarded = ['id'];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'channel_connection_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
