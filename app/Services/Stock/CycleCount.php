<?php

namespace App\Services\Stock;

use App\Models\Branches\Branch;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Models\Stock\StockTake;
use App\Models\User;
use App\Services\Purchasing\Reorder;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A few products counted every day instead of the whole branch at once (cycle counting).
 *   Every product comes up at least every N days (Settings, Stock).
 *   Best sellers by sales value come up more often: the top 20% every N/3 days, the next 30% every 2N/3 days.
 *   A product whose last count changed the number comes up twice as soon.
 */
class CycleCount
{
    public function __construct(private Reorder $reorder) {}

    /** @return Collection<int, int> product ids due at the branch, most overdue first, at most $limit */
    public function due(Branch $branch, int $limit): Collection
    {
        $every = (int) Settings::get('stock.cycle_every_days');
        $daily = $this->reorder->dailySales($branch);
        $stocks = Stock::where('branch_id', $branch->id)->whereHas('product', fn ($product) => $product->withoutTrashed())
            ->with('product:id,price')->get()
            ->sortByDesc(fn (Stock $stock) => ($daily[$stock->product_id] ?? 0) * $stock->product->price)->values();
        $selling = $stocks->filter(fn (Stock $stock) => ($daily[$stock->product_id] ?? 0) > 0)->count();
        $wasOff = StockMovement::where('branch_id', $branch->id)->where('reason', 'count')->where('change', '!=', 0)
            ->where('created_at', '>=', now()->subDays($every))->distinct()->pluck('product_id')->flip();

        return $stocks->map(function (Stock $stock, int $rank) use ($every, $selling, $wasOff) {
            $interval = match (true) {
                $rank < $selling * 0.2 => $every / 3,
                $rank < $selling * 0.5 => $every * 2 / 3,
                default => $every,
            } / (isset($wasOff[$stock->product_id]) ? 2 : 1);
            // Never counted: due once it has been in the shop that long.
            $days = ($stock->counted_at ?? $stock->created_at)->diffInHours(now()) / 24;

            return ['product_id' => $stock->product_id, 'overdue' => $days / max(1, $interval)];
        })
            ->filter(fn ($line) => $line['overdue'] >= 1)
            ->sortByDesc('overdue') // stable, so ties stay in sales-value order
            ->take($limit)->pluck('product_id')->values();
    }

    /** Starts today's count at the branch. $user is null when the morning job starts it. */
    public function start(Branch $branch, ?User $user): StockTake
    {
        return DB::transaction(function () use ($branch, $user) {
            Branch::lockForUpdate()->find($branch->id);
            if ($open = StockTake::where('branch_id', $branch->id)->where('status', 'counting')->first()) {
                throw ValidationException::withMessages(['cycle' => "{$branch->name} is already counting in {$open->number()}. Finish or cancel it first."]);
            }
            $due = $this->due($branch, (int) Settings::get('stock.cycle_per_day'));
            if ($due->isEmpty()) {
                throw ValidationException::withMessages(['cycle' => "Nothing is due at {$branch->name}: every product was counted recently enough."]);
            }
            $take = StockTake::create([
                'branch_id' => $branch->id, 'user_id' => $user?->id, 'cycle' => true,
                'note' => 'Daily count: '.$due->count().' '.str('product')->plural($due->count()).' due',
            ]);
            $take->lines()->createMany($due->map(fn ($id) => ['product_id' => $id]));

            return $take;
        });
    }
}
