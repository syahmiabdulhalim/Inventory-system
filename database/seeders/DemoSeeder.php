<?php

namespace Database\Seeders;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Sample shop for local demos. Run with: php artisan db:seed --class=DemoSeeder */
class DemoSeeder extends Seeder
{
    /** name, SKU, reorder point, price, opening stock, then changes as [days ago, reason, amount, person, note] */
    private const PRODUCTS = [
        ['Cement 50kg', 'CEM-50', 20, 21.50, 60, [[19, 'sold', 25, 'farid'], [11, 'sold', 18, 'mei'], [10, 'received', 40, 'aina', 'Delivery from supplier'], [3, 'sold', 30, 'farid'], [1, 'sold', 12, 'mei']]],
        ['Red clay brick', 'BRK-RED', 500, 0.65, 2000, [[17, 'sold', 600, 'farid'], [8, 'damaged', 45, 'mei', 'Pallet tipped over'], [2, 'sold', 400, 'farid']]],
        ['PVC pipe 20mm', 'PVC-20', 15, 7.90, 40, [[15, 'sold', 12, 'mei'], [6, 'sold', 9, 'farid']]],
        ['White emulsion paint 5L', 'PNT-W5', 8, 48.00, 18, [[16, 'sold', 5, 'mei'], [9, 'damaged', 1, 'farid', 'Leaking lid'], [4, 'sold', 6, 'mei']]],
        ['Paint brush set', 'PB-03', 6, 12.00, 15, [[14, 'sold', 8, 'farid'], [5, 'sold', 7, 'mei']]],
        ['Claw hammer', 'HMR-16', 5, 24.90, 14, [[13, 'sold', 3, 'farid'], [7, 'count', 10, 'aina', 'One missing from the shelf']]],
        ['Wood screws 1 inch, box of 100', 'SCR-100', 10, 6.50, 35, [[12, 'sold', 14, 'mei'], [2, 'sold', 6, 'farid']]],
        ['Door hinge, pair', 'HNG-2', 12, 5.20, 30, [[18, 'sold', 10, 'farid'], [7, 'count', 21, 'aina', 'Found one behind the rack'], [1, 'sold', 4, 'mei']]],
        ['LED bulb 9W', 'LED-09', 20, 8.90, 50, [[14, 'sold', 22, 'mei'], [6, 'sold', 15, 'farid'], [5, 'received', 48, 'aina'], [0, 'sold', 10, 'mei']]],
        ['Extension cord 5m', 'EXT-5', 4, 32.00, 9, [[10, 'sold', 3, 'farid'], [0, 'sold', 2, 'farid']]],
        ['Garden hose 15m', 'HSE-15', 3, 39.90, 7, [[9, 'sold', 2, 'mei']]],
        ['Padlock 40mm', 'PAD-40', 8, 15.50, 24, [[16, 'sold', 7, 'mei'], [3, 'sold', 5, 'farid']]],
    ];

    public function run(): void
    {
        if (Product::withTrashed()->where('sku', self::PRODUCTS[0][1])->exists()) {
            $this->command?->warn('The sample shop is already here. Nothing was added.');

            return;
        }

        $this->call(RoleSeeder::class);

        $branch = Branch::orderBy('id')->first();
        $people = [];
        foreach (['aina' => ['Aina', 'manager'], 'farid' => ['Farid', 'staff'], 'mei' => ['Mei', 'staff']] as $key => [$name, $role]) {
            $people[$key] = User::where('email', "$key@example.com")->first()
                ?? User::factory()->create(['name' => $name, 'email' => "$key@example.com", 'branch_id' => $branch->id])->assignRole($role);
        }

        // Every change goes through record() in date order, so the numbers always add up.
        $events = [];
        foreach (self::PRODUCTS as $i => [$name, $sku, $reorder, $price, $opening, $changes]) {
            $events[] = [21 * 1440 - $i, function () use ($name, $sku, $reorder, $price, $opening, $branch, $people) {
                $stock = Product::create(['name' => $name, 'sku' => $sku, 'price' => $price])->stockAt($branch);
                $stock->update(['low_stock_threshold' => $reorder]);
                $stock->record('opening', $opening, $people['aina']);
            }];

            foreach ($changes as $change) {
                [$daysAgo, $reason, $amount, $person] = $change;
                $events[] = [$daysAgo * 1440 + 15 + $i * 7, fn () => Product::where('sku', $sku)->sole()->stockAt($branch)
                    ->record($reason, $amount, $people[$person], $change[4] ?? null)];
            }
        }
        usort($events, fn ($a, $b) => $b[0] <=> $a[0]);

        $now = now();
        try {
            foreach ($events as [$minutesAgo, $record]) {
                Carbon::setTestNow($now->copy()->subMinutes($minutesAgo));
                $record();
            }
        } finally {
            Carbon::setTestNow();
        }
    }
}
