<?php

namespace App\Models\Products;

use App\Models\Stock\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Product extends Model
{
    use SoftDeletes;
    protected $fillable = ['name', 'description', 'sku', 'quantity', 'low_stock_threshold', 'price', 'photo'];

    public function isLowStock(): bool
    {
        return $this->quantity <= $this->low_stock_threshold;
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function latestMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class)->latestOfMany();
    }

    /** The only way stock should change: updates the quantity and its history together. */
    public function recordMovement(string $reason, int $amount, User $user, ?string $note = null): StockMovement
    {
        return DB::transaction(function () use ($reason, $amount, $user, $note) {
            $product = static::lockForUpdate()->findOrFail($this->id);

            $change = match ($reason) {
                'opening', 'received' => $amount,
                'sold', 'damaged' => -$amount,
                'count' => $amount - $product->quantity,
            };

            if ($product->quantity + $change < 0) {
                throw ValidationException::withMessages([
                    'amount' => "Only {$product->quantity} in stock. If that is wrong, record a stock count first.",
                ]);
            }

            $product->update(['quantity' => $product->quantity + $change]);

            return $product->movements()->create([
                'user_id' => $user->id,
                'reason' => $reason,
                'change' => $change,
                'quantity_after' => $product->quantity,
                'note' => $note,
            ]);
        });
    }
}
