<?php

namespace App\Services\Stock;

use App\Models\Branches\Branch;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Notifications\Alert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Losses (damaged, or counted short) far above normal: an early sign of theft, breakage or wrong records.
 * Last week is set against the 12 weeks before it, per product and per person at each branch.
 */
class LossWatch
{
    /** At least this many units in the week, and this many times the usual week. */
    public const MIN_UNITS = 5;

    public const TIMES = 3;

    public const WEEKS = 12;

    /** @return Collection<int, array{branch: Branch, by: string, name: string, units: int, usual: float}> */
    public function unusual(): Collection
    {
        $tz = config('app.shop_timezone');
        $end = CarbonImmutable::today($tz);
        $start = $end->subDays(7);
        $from = $start->subWeeks(self::WEEKS);

        $losses = StockMovement::with('product', 'user')->where('created_at', '>=', $from->utc())->where('created_at', '<', $end->utc())
            ->where(fn ($query) => $query->where('reason', 'damaged')->orWhere(fn ($query) => $query->where('reason', 'count')->where('change', '<', 0)))
            ->get();
        $branches = Branch::all()->keyBy('id');

        $flag = fn (Collection $movements, string $by, callable $key, callable $name) => $movements->groupBy(fn ($m) => $m->branch_id.'-'.$key($m))
            ->map(function ($group) use ($start, $by, $name, $branches) {
                $week = -(int) $group->filter(fn ($m) => $m->created_at->gte($start))->sum('change');
                $usual = -$group->filter(fn ($m) => $m->created_at->lt($start))->sum('change') / self::WEEKS;

                return ['branch' => $branches[$group->first()->branch_id], 'by' => $by, 'name' => $name($group->first()), 'units' => $week, 'usual' => round($usual, 1)];
            })
            ->filter(fn ($row) => $row['units'] >= self::MIN_UNITS && $row['units'] >= self::TIMES * $row['usual'])->values();

        return $flag($losses, 'product', fn ($m) => $m->product_id, fn ($m) => $m->product->name)
            // Only changes a person made; the marketplaces' own changes have no one to ask.
            ->concat($flag($losses->whereNotNull('user_id'), 'person', fn ($m) => $m->user_id, fn ($m) => $m->user?->name ?? 'A deleted user'))
            ->sortByDesc('units')->values();
    }

    /** One alert per branch to people who see every branch; returns how many branches had something. */
    public function alert(): int
    {
        $people = User::permission('reports.view')->active()->with('roles')->get()->filter->seesAllBranches();
        $start = CarbonImmutable::today(config('app.shop_timezone'))->subDays(7);
        $usual = fn ($row) => $row['usual'] > 0 ? 'usually '.rtrim(rtrim(number_format($row['usual'], 1), '0'), '.').' a week' : 'usually none';

        return $this->unusual()->groupBy(fn ($row) => $row['branch']->id)->each(function ($rows) use ($people, $start, $usual) {
            $branch = $rows->first()['branch'];
            $lines = $rows->take(5)->map(fn ($row) => $row['by'] === 'person'
                ? "{$row['name']} recorded {$row['units']} lost or short ({$usual($row)})"
                : "{$row['name']}: {$row['units']} lost or short ({$usual($row)})");
            Notification::send($people, new Alert("Unusual losses at {$branch->name} last week",
                $lines->implode('. ').'. Worth a look: check the shelf, the records and who was on.',
                route('reports.index', ['period' => 'week', 'date' => $start->format('Y-m-d'), 'branch' => $branch->id]), 'critical'));
        })->count();
    }
}
