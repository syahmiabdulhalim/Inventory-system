<?php

namespace App\Models\Stock;

use App\Jobs\PushStockToShopify;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** How many of one product one branch has. */
class Stock extends Model
{
    protected $fillable = ['branch_id', 'product_id', 'quantity', 'low_stock_threshold'];

    protected $casts = ['shopify_updated_at' => 'datetime'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * The only way stock should change: updates the quantity and its history together.
     * $other is the branch on the other end of a transfer. $user is null for changes made in Shopify.
     */
    public function record(string $reason, int $amount, ?User $user, ?string $note = null, ?Branch $other = null): StockMovement
    {
        return DB::transaction(function () use ($reason, $amount, $user, $note, $other) {
            $stock = static::lockForUpdate()->findOrFail($this->id);

            $change = match ($reason) {
                'opening', 'received', 'transfer_in' => $amount,
                'sold', 'damaged', 'transfer_out' => -$amount,
                'count', 'shopify' => $amount - $stock->quantity,
            };

            if ($stock->quantity + $change < 0) {
                throw ValidationException::withMessages([
                    'amount' => "Only {$stock->quantity} in stock. If that is wrong, record a stock count first.",
                ]);
            }

            $stock->update(['quantity' => $stock->quantity + $change]);

            // Changes that came from Shopify are not sent back to it.
            if ($reason !== 'shopify' && $stock->branch()->whereNotNull('shopify_location_id')->exists()) {
                PushStockToShopify::dispatch($stock->id);
            }

            return StockMovement::create([
                'product_id' => $stock->product_id,
                'branch_id' => $stock->branch_id,
                'transfer_branch_id' => $other?->id,
                'user_id' => $user?->id,
                'reason' => $reason,
                'change' => $change,
                'quantity_after' => $stock->quantity,
                'note' => $note,
                'unit_price' => $reason === 'sold' ? $stock->product->price : null,
            ]);
        });
    }
}
