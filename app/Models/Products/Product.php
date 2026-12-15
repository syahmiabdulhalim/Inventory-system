<?php

namespace App\Models\Products;

use App\Models\Branches\Branch;
use App\Models\Concerns\Audited;
use App\Models\Purchasing\Supplier;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Notifications\Alert;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use Audited, SoftDeletes;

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
        // A higher cost (from a delivery or typed in) that leaves too little profit: say so, with a price that fixes it.
        static::updated(function (Product $product) {
            $old = $product->getOriginal('cost_price');
            if ($product->wasChanged('cost_price') && (float) $product->cost_price > (float) $old) {
                $product->warnIfMarginLow($old === null ? null : (float) $old);
            }
        });
    }

    /** Profit as a share of the price, in %; null without a price or a cost. */
    public function margin(): ?float
    {
        return (float) $this->price > 0 && $this->cost_price !== null
            ? round(((float) $this->price - (float) $this->cost_price) / (float) $this->price * 100, 1) : null;
    }

    private function warnIfMarginLow(?float $oldCost): void
    {
        $min = (int) Settings::get('alerts.min_margin');
        $margin = $this->margin();
        if ($min === 0 || $margin === null || $margin >= $min) {
            return;
        }
        // The lowest price that keeps the minimum, rounded up to the currency's smallest unit.
        $unit = 10 ** Settings::decimals();
        $price = ceil((float) $this->cost_price / (1 - $min / 100) * $unit - 1e-9) / $unit;
        Alert::toPermission('costs.view', "{$this->name}: profit is down to ".rtrim(rtrim(number_format($margin, 1), '0'), '.').'%',
            'Cost went '.($oldCost === null ? '' : 'from '.Settings::money($oldCost).' ').'to '.Settings::money($this->cost_price)
                .'. At '.Settings::money($this->price).", that is under your {$min}%. To keep {$min}%, sell at ".Settings::money($price).' or more.',
            route('products.edit', $this), $margin <= 0 ? 'critical' : 'warning');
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

    /** @return list<string> */
    public function auditFields(): array
    {
        return ['name', 'sku', 'barcode', 'price', 'cost_price', 'supplier_id'];
    }

    public function auditName(): string
    {
        return "{$this->name} ({$this->sku})";
    }
}
