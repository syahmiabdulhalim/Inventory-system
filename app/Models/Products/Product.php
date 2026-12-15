<?php

namespace App\Models\Products;

use App\Models\Branches\Branch;
use App\Models\Purchasing\Supplier;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'description', 'sku', 'barcode', 'price', 'cost_price', 'photo', 'supplier_id'];

    protected static function booted(): void
    {
        // Every branch gets a stock line for a new product, starting at 0.
        static::created(function (Product $product) {
            DB::table('stocks')->insertUsing(
                ['branch_id', 'product_id', 'created_at', 'updated_at'],
                DB::table('branches')->selectRaw('id, ?, ?, ?', [$product->id, now(), now()])
            );
        });
    }

    /**
     * Products with one branch's stock: adds quantity, low_stock_threshold and latest_movement_id.
     */
    public function scopeAtBranch(Builder $query, Branch $branch): void
    {
        $query->join('stocks', fn ($join) => $join->on('stocks.product_id', '=', 'products.id')->where('stocks.branch_id', $branch->id))
            ->select('products.*', 'stocks.quantity', 'stocks.low_stock_threshold', 'stocks.reorder_auto')
            ->addSelect(['latest_movement_id' => StockMovement::select('id')
                ->whereColumn('product_id', 'products.id')->where('branch_id', $branch->id)->latest('id')->limit(1)]);
    }

    /** Needs a product loaded with atBranch(). */
    public function isLowStock(): bool
    {
        return $this->quantity <= $this->low_stock_threshold;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function stockAt(Branch $branch): Stock
    {
        return $this->stocks()->where('branch_id', $branch->id)->firstOrFail();
    }

    /** More photos, after the main one. */
    public function photos(): HasMany
    {
        return $this->hasMany(ProductPhoto::class)->orderBy('position')->orderBy('id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** The latest change at the branch picked by atBranch(). */
    public function latestMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'latest_movement_id');
    }
}
