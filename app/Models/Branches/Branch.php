<?php

namespace App\Models\Branches;

use App\Models\Concerns\Audited;
use App\Models\Stock\Stock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Branch extends Model
{
    use Audited;

    protected $fillable = ['name', 'shopify_location_id'];

    protected $casts = ['walmart_linked' => 'boolean'];

    protected static function booted(): void
    {
        // A new branch starts with every product at 0, using the first branch's reorder points.
        static::created(function (Branch $branch) {
            $first = static::whereKeyNot($branch->id)->min('id');
            if ($first) {
                DB::table('stocks')->insertUsing(
                    ['branch_id', 'product_id', 'quantity', 'low_stock_threshold', 'created_at', 'updated_at'],
                    DB::table('stocks')->where('branch_id', $first)
                        ->selectRaw('?, product_id, 0, low_stock_threshold, ?, ?', [$branch->id, now(), now()])
                );
            }
        });
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The branch whose stock the signed-in person sees and changes.
     * Admins and managers can switch branch; everyone else stays in their own.
     */
    public static function current(): ?self
    {
        $user = auth()->user();

        if (! $user->seesAllBranches()) {
            // With only one branch there is nobody to keep apart, so new sign-ups can start straight away.
            return $user->branch ?? (static::count() === 1 ? static::first() : null);
        }

        return static::find(session('branch_id')) ?? $user->branch ?? static::orderBy('id')->first();
    }

    /** Same as current(), but stops the request for someone who has no branch yet. */
    public static function currentOrFail(): self
    {
        return static::current() ?? abort(403, 'You are not in a branch yet. Ask an admin to add you to one.');
    }

    /** @return list<string> */
    public function auditFields(): array
    {
        return ['name', 'walmart_linked'];
    }

    public function auditName(): string
    {
        return $this->name;
    }
}
