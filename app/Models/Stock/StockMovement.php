<?php

namespace App\Models\Stock;

use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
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

    protected $fillable = ['product_id', 'branch_id', 'transfer_branch_id', 'user_id', 'reason', 'change', 'quantity_after', 'note', 'unit_price', 'unit_cost', 'channel', 'stock_reason_id', 'photo', 'client_id'];

    protected $casts = ['unit_price' => 'decimal:2', 'unit_cost' => 'decimal:2'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stockReason(): BelongsTo
    {
        return $this->belongsTo(StockReason::class);
    }

    /** The branch on the other end of a transfer. */
    public function transferBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Who made the change, or null for stock that was there before history began. */
    public function byName(): ?string
    {
        return match ($this->reason) {
            'existing' => null,
            'shopify' => 'Shopify',
            // Marketplace orders have no user; name the marketplace instead.
            default => $this->user->name ?? ($this->channel ? (ChannelConnection::CHANNELS[$this->channel] ?? ucfirst($this->channel)) : 'Deleted user'),
        };
    }

    public function label(): string
    {
        return match ($this->reason) {
            'transfer_out' => 'Sent to '.$this->transferBranch->name,
            'transfer_in' => 'Received from '.$this->transferBranch->name,
            'shopify' => 'Changed in Shopify',
            'custom_in', 'custom_out' => $this->stockReason->name,
            default => self::REASONS[$this->reason]
                ?? ['opening' => 'Opening stock', 'existing' => 'Stock when history began'][$this->reason],
        };
    }
}
