<?php

namespace App\Models\Channels;

use App\Models\Branches\Branch;
use App\Services\Channels\LazadaClient;
use App\Services\Channels\Marketplace;
use App\Services\Channels\ShopeeClient;
use App\Services\Channels\TikTokShopClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Shopee or Lazada shop this app is allowed to read and update. */
class ChannelConnection extends Model
{
    public const CHANNELS = ['shopee' => 'Shopee', 'lazada' => 'Lazada', 'tiktok' => 'TikTok Shop'];

    protected $guarded = ['id'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'access_expires_at' => 'datetime',
        'refresh_expires_at' => 'datetime',
        'orders_synced_at' => 'datetime',
        'listings_synced_at' => 'datetime',
    ];

    public static function client(string $channel): Marketplace
    {
        return app(['shopee' => ShopeeClient::class, 'lazada' => LazadaClient::class, 'tiktok' => TikTokShopClient::class][$channel]);
    }

    public function marketplace(): Marketplace
    {
        return self::client($this->channel);
    }

    public function label(): string
    {
        return self::CHANNELS[$this->channel];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(ChannelListing::class);
    }

    public function orderLines(): HasMany
    {
        return $this->hasMany(ChannelOrderLine::class);
    }
}
