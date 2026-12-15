<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Branch $north;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->north = Branch::create(['name' => 'North']);

        // All times below are UTC; Malaysia is 8 hours ahead.
        $this->travelTo('2026-11-30 12:00:00');
        $this->pen = Product::create(['name' => 'Pen', 'sku' => 'PEN-1', 'price' => 2.5]);
        $this->pen->stockAt($this->main)->record('opening', 100, $this->admin);
        $this->pen->stockAt($this->main)->record('sold', 7, $this->admin); // 30 Nov in Malaysia: last month

        $this->travelTo('2026-11-30 16:30:00'); // 12:30 am, 1 Dec in Malaysia
        $this->pen->stockAt($this->main)->record('sold', 3, $this->admin);
        $this->travelTo('2026-12-02 03:00:00');
        $this->pen->stockAt($this->main)->record('sold', 2, $this->admin);
        $this->pen->stockAt($this->main)->record('damaged', 1, $this->admin);
        $this->pen->stockAt($this->main)->record('transfer_out', 10, $this->admin, null, $this->north);
        $this->pen->stockAt($this->north)->record('transfer_in', 10, $this->admin, null, $this->main);
        $this->pen->stockAt($this->north)->record('sold', 4, $this->admin);
        $this->travelTo('2026-12-15 04:00:00');
    }

    public function test_monthly_report_counts_only_the_period_in_malaysian_time(): void
    {
        $this->actingAs($this->admin)->get(route('reports.index', ['period' => 'month', 'branch' => $this->main->id]))
            ->assertOk()
            ->assertViewHas('totals', fn ($t) => [$t['sold'], $t['sales'], $t['received'], $t['damaged'], $t['sent'], $t['net']] === [5, 12.5, 0, 1, 10, -16])
            ->assertSee('Main branch, December 2026')
            ->assertSee('RM12.50');

        $this->actingAs($this->admin)->get(route('reports.index', ['period' => 'month', 'date' => '2026-11-10', 'branch' => $this->main->id]))
            ->assertViewHas('totals', fn ($t) => [$t['sold'], $t['received']] === [7, 100]);
    }

    public function test_sales_keep_the_price_they_were_sold_at(): void
    {
        $this->pen->update(['price' => 4]);
        $this->pen->stockAt($this->main)->record('sold', 1, $this->admin);

        // 5 earlier at RM2.50, then 1 at RM4.
        $this->actingAs($this->admin)->get(route('reports.index', ['branch' => $this->main->id]))
            ->assertViewHas('totals', fn ($t) => $t['sold'] === 6 && $t['sales'] === 16.5);
        $this->actingAs($this->admin)->get(route('products.show', $this->pen))
            ->assertSeeInOrder(['RM4.00 each', 'RM2.50 each']);
    }

    public function test_trend_puts_sales_in_the_right_day(): void
    {
        $this->actingAs($this->admin)->get(route('reports.index', ['period' => 'week', 'date' => '2026-12-02', 'branch' => 'all']))
            ->assertViewHas('trend', fn ($trend) => $trend->pluck('sold')->all() === [7, 3, 6, 0, 0, 0, 0]
                && $trend->first()['label'] === 'Mon 30')
            ->assertSee('Tue 1 Dec 2026: 3 sold');
    }

    public function test_all_branches_shows_each_branch(): void
    {
        $this->actingAs($this->admin)->get(route('reports.index', ['branch' => 'all']))
            ->assertSee('All branches, December 2026')
            ->assertViewHas('totals', fn ($t) => $t['sold'] === 9 && $t['sent'] === 10 && $t['transferred_in'] === 10)
            ->assertViewHas('byBranch', fn ($rows) => $rows->map(fn ($r) => [$r['branch']->name, $r['sold']])->all() === [['Main branch', 5], ['North', 4]])
            ->assertViewHas('products', fn ($rows) => $rows->sole()['stock_now'] === 100 - 7 - 3 - 2 - 1 - 4);
    }

    public function test_staff_only_get_their_own_branch(): void
    {
        $staff = User::factory()->create(['branch_id' => $this->north->id])->assignRole('staff');

        foreach (['all', (string) $this->main->id] as $branch) {
            $this->actingAs($staff)->get(route('reports.index', ['branch' => $branch]))
                ->assertSee('North, December 2026')->assertDontSee('Main branch, December')
                ->assertViewHas('totals', fn ($t) => $t['sold'] === 4)
                ->assertDontSee('All branches');
        }
    }

    public function test_csv_lists_products_and_defuses_formulas(): void
    {
        $this->pen->update(['name' => '=HYPERLINK("http://evil")']);

        $response = $this->actingAs($this->admin)->get(route('reports.export', ['branch' => $this->main->id]))->assertOk();

        $this->assertStringContainsString('stock-report-main-branch-2026-12-01-month.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Period,"1 Dec 2026 to 31 Dec 2026"', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://evil\"\")\",PEN-1,5,12.50,,0,1,10,0,0,0,0,-16,77", $csv);
    }

    public function test_pdf_is_a_real_pdf_for_the_chosen_branch(): void
    {
        $response = $this->actingAs($this->admin)->get(route('reports.pdf', ['branch' => 'all']))->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('stock-report-all-branches-2026-12-01-month.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $staff = User::factory()->create(['branch_id' => $this->north->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('reports.pdf', ['branch' => 'all']))
            ->assertHeader('Content-Disposition', 'attachment; filename=stock-report-north-2026-12-01-month.pdf');
    }

    public function test_bad_input_is_refused_and_next_stops_at_today(): void
    {
        $this->actingAs($this->admin)->get(route('reports.index', ['period' => 'decade']))->assertSessionHasErrors('period');
        $this->actingAs($this->admin)->get(route('reports.index', ['date' => '15-12-2026']))->assertSessionHasErrors('date');
        $this->actingAs($this->admin)->get(route('reports.index'))->assertViewHas('next', null)->assertViewHas('previous', '2026-11-30');
    }
}
