<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Stock\StockTake;
use App\Models\User;
use App\Notifications\Alert;
use App\Services\Stock\CycleCount;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CycleCountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
    }

    /** Products in the shop for 100 days, none counted yet. */
    private function products(array $prices): array
    {
        $this->travel(-100)->days();
        $made = array_map(fn ($sku, $price) => $this->makeProduct(['name' => $sku, 'sku' => $sku, 'quantity' => 50, 'low_stock_threshold' => 5, 'price' => $price]),
            array_keys($prices), $prices);
        $this->travelBack();

        return $made;
    }

    private function due(int $limit = 15): array
    {
        return app(CycleCount::class)->due($this->main, $limit)->all();
    }

    public function test_best_sellers_and_counts_that_were_off_come_up_first_and_recent_counts_wait(): void
    {
        [$phone, $pen, $clip, $tape] = $this->products(['PHONE' => 900, 'PEN' => 2, 'CLIP' => 1, 'TAPE' => 1]);
        $phone->stockAt($this->main)->record('sold', 3, $this->admin);
        // CLIP's count 60 days ago was off by one: due after 45 days instead of 90.
        $this->travel(-60)->days();
        $clip->stockAt($this->main)->record('count', 49, $this->admin, 'Shelf');
        $this->travelBack();
        $tape->stockAt($this->main)->update(['counted_at' => now()->subDays(10)]);

        $this->assertSame([$phone->id, $clip->id, $pen->id], $this->due());
        $this->assertSame([$phone->id, $clip->id], $this->due(2));
    }

    public function test_todays_count_has_only_whats_due_and_a_count_resets_the_clock(): void
    {
        [$pen, $clip] = $this->products(['PEN' => 2, 'CLIP' => 1]);
        $this->get(route('stock-takes.index'))->assertSee('Count 2 due today');

        $this->post(route('stock-takes.cycle'))->assertRedirect();
        $take = StockTake::sole();
        $this->assertTrue($take->cycle);
        $this->assertSame([$pen->id, $clip->id], $take->lines()->pluck('product_id')->all());
        $this->get(route('stock-takes.index'))->assertDontSee('due today');
        $this->post(route('stock-takes.cycle'))->assertSessionHasErrors(['cycle' => "{$this->main->name} is already counting in {$take->number()}. Finish or cancel it first."]);

        // PEN counted and right, CLIP left: only PEN is done.
        $this->post(route('stock-takes.count', $take), ['counts' => [$take->lines()->firstWhere('product_id', $pen->id)->id => 50]])->assertSessionHasNoErrors();
        $this->post(route('stock-takes.apply', $take))->assertSessionHasNoErrors();
        $this->assertNotNull($pen->stockAt($this->main)->counted_at);
        $this->assertSame([$clip->id], $this->due());

        $this->post(route('stock-takes.cycle'));
        $this->assertSame([$clip->id], StockTake::latest('id')->first()->lines()->pluck('product_id')->all());

        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->post(route('stock-takes.cycle'))->assertForbidden();
    }

    public function test_the_morning_job_starts_a_count_where_something_is_due_and_tells_that_branch(): void
    {
        Notification::fake();
        $this->products(['PEN' => 2]);
        // A new branch's stock is new, so nothing there is due yet.
        $north = Branch::create(['name' => 'North']);
        $here = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $there = User::factory()->create(['branch_id' => $north->id])->assignRole('staff');

        $this->artisan('inventory:cycle-count')->expectsOutputToContain('Daily counts are off')->assertSuccessful();
        $this->assertSame(0, StockTake::count());

        Settings::set(['stock.cycle_daily' => true]);
        $this->artisan('inventory:cycle-count')->expectsOutputToContain('Nothing is due at North')->assertSuccessful();
        $this->assertSame([$this->main->id], StockTake::pluck('branch_id')->all());
        Notification::assertSentTo($here, Alert::class, fn (Alert $alert) => str_contains($alert->title, "Today's count at {$this->main->name}"));
        Notification::assertNotSentTo($there, Alert::class);
    }
}
