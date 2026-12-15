<?php

namespace App\Models\Stock;

use App\Jobs\PushStockToChannel;
use App\Jobs\PushStockToShopify;
use App\Jobs\PushStockToWalmart;
use App\Models\Branches\Branch;
use App\Models\Channels\ChannelListing;
use App\Models\Products\Product;
use App\Models\User;
use App\Notifications\LowStock;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** How many of one product one branch has. SmartBox, syahmiAbdulHalim, SBX-F961A11C1626. */
class Stock extends Model
{
    protected $fillable = ['branch_id', 'product_id', 'quantity', 'low_stock_threshold', 'reorder_auto', 'counted_at'];

    protected $casts = ['shopify_updated_at' => 'datetime', 'walmart_checked_at' => 'datetime', 'reorder_auto' => 'boolean', 'counted_at' => 'datetime'];

    /** What marketplaces are told: stock less the buffer kept back (Settings, Marketplaces), never below 0. */
    public static function forSale(int $quantity): int
    {
        return max(0, $quantity - (int) Settings::get('marketplaces.buffer'));
    }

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
     * $channel is 'walmart' for a Walmart order, null for everything else.
     * $custom is the shop's own reason; $reason is then ignored and taken from its direction.
     */
    public function record(string $reason, int $amount, ?User $user, ?string $note = null, ?Branch $other = null, ?string $channel = null, ?StockReason $custom = null): StockMovement
    {
        $reason = $custom ? 'custom_'.$custom->direction : $reason;

        return DB::transaction(function () use ($reason, $amount, $user, $note, $other, $channel, $custom) {
            $stock = static::lockForUpdate()->findOrFail($this->id);

            $change = match ($reason) {
                'opening', 'received', 'transfer_in', 'custom_in' => $amount,
                'sold', 'damaged', 'transfer_out', 'custom_out' => -$amount,
                'count', 'shopify' => $amount - $stock->quantity,
            };

            if ($stock->quantity + $change < 0) {
                throw ValidationException::withMessages([
                    'amount' => "Only {$stock->quantity} in stock. If that is wrong, record a stock count first.",
                ]);
            }

            $before = $stock->quantity;
            // A count also says when the product was last counted, for the daily counts.
            $stock->update(['quantity' => $stock->quantity + $change] + ($reason === 'count' ? ['counted_at' => now()] : []));

            // Alert when stock first drops to the reorder point, and again when it runs out; not on every sale.
            $reachedReorder = $before > $stock->low_stock_threshold && $stock->quantity <= $stock->low_stock_threshold;
            if ($reachedReorder || ($before > 0 && $stock->quantity === 0)) {
                $ownBranchToo = Settings::get('alerts.notify_branch_staff');
                $people = User::permission('products.view')->active()->with('roles')->get()
                    ->filter(fn (User $user) => $user->seesAllBranches() || ($ownBranchToo && $user->branch_id === $stock->branch_id));
                Notification::send($people, new LowStock($stock));
            }

            // Walmart already counted its own order; sending ours back could undo a newer Walmart sale.
            if ($channel !== 'walmart' && $stock->branch->walmart_linked) {
                PushStockToWalmart::dispatch($stock->id);
            }

            // Same for Shopee and Lazada: every other connected marketplace gets the new number.
            ChannelListing::where('product_id', $stock->product_id)
                ->whereHas('connection', fn ($query) => $query->where('branch_id', $stock->branch_id)->where('channel', '!=', $channel ?? ''))
                ->pluck('id')->each(fn ($id) => PushStockToChannel::dispatch($id));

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
                'unit_cost' => $reason === 'sold' ? $stock->product->cost_price : null,
                'channel' => $channel,
                'stock_reason_id' => $custom?->id,
            ]);
        });
    }
}
