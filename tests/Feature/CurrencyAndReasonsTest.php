<?php

namespace Tests\Feature;

use App\Models\Products\Product;
use App\Models\Stock\StockReason;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrencyAndReasonsTest extends TestCase
{
    use RefreshDatabase;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 2, 'price' => 2.5]);
        $this->pen = Product::sole();
    }

    public function test_currency_changes_every_price_and_the_limits(): void
    {
        $this->get(route('products.index'))->assertSee('RM2.50');
        $this->put(route('settings.update', 'general'), ['general_currency' => 'XXX'])->assertSessionHasErrors('general_currency');
        $this->put(route('settings.update', 'general'), ['general_currency' => 'IDR'])->assertSessionHasNoErrors();

        $this->get(route('products.index'))->assertSee('Rp3')->assertDontSee('RM2.50');
        $this->get(route('products.create'))->assertSee('Price (Rp)');
        $this->get(route('reports.index'))->assertSee('Rp0');
        $this->assertSame('-Rp1,500,000', Settings::money(-1500000));

        // Rupiah: millions are fine, cents are not.
        $this->put(route('products.update', $this->pen), ['name' => 'Pen', 'sku' => 'PEN-1', 'low_stock_threshold' => 2, 'price' => 1500000])->assertSessionHasNoErrors();
        $this->put(route('products.update', $this->pen), ['name' => 'Pen', 'sku' => 'PEN-1', 'low_stock_threshold' => 2, 'price' => 1500.5])
            ->assertSessionHasErrors(['price' => 'Use whole numbers only, with no decimal places.']);
        $this->assertEquals(1500000, $this->pen->fresh()->price);

        $this->put(route('settings.update', 'general'), ['general_currency' => 'MYR']);
        $this->put(route('products.update', $this->pen), ['name' => 'Pen', 'sku' => 'PEN-1', 'low_stock_threshold' => 2, 'price' => 1500000])
            ->assertSessionHasErrors(['price' => 'The price can be at most RM999,999.99. Check for an extra digit.']);
    }

    public function test_admins_add_their_own_stock_reasons_and_staff_use_them(): void
    {
        $add = fn (array $data) => $this->post(route('stock-reasons.store'), $data);
        $add(['reason_name' => 'sold', 'direction' => 'out'])->assertSessionHasErrors('reason_name', null, 'newReason');
        $add(['reason_name' => 'Sample given', 'direction' => 'sideways'])->assertSessionHasErrors('direction', null, 'newReason');
        $add(['reason_name' => ' Sample given ', 'direction' => 'out', 'note_required' => 1])->assertSessionHasNoErrors();
        $add(['reason_name' => 'SAMPLE GIVEN', 'direction' => 'out'])->assertSessionHasErrors('reason_name', null, 'newReason');
        $add(['reason_name' => 'Returned by customer', 'direction' => 'in']);
        [$returned, $sample] = [StockReason::firstWhere('direction', 'in'), StockReason::firstWhere('direction', 'out')];
        $this->assertSame('Sample given', $sample->name);

        $record = fn (StockReason $r, array $extra = []) => $this->post(route('products.movements.store', $this->pen), ['reason' => 'custom:'.$r->id, 'amount' => 3] + $extra);
        $this->get(route('products.show', $this->pen))->assertSeeInOrder(['Sample given', '−', '(takes stock away)'])->assertSee('value="custom:'.$sample->id.'"', false);
        $record($sample)->assertSessionHasErrors(['note' => 'Add a note for Sample given.']);
        $record($sample, ['note' => 'For the school fair'])->assertSessionHasNoErrors();
        $this->travel(11)->seconds();
        $record($returned)->assertSessionHasNoErrors();
        $this->assertSame(10, $this->quantity($this->pen));
        $this->get(route('products.show', $this->pen))->assertSee('Returned by customer')->assertSee('For the school fair');

        // Switched off: gone from the form and refused, but history keeps the name.
        $this->put(route('stock-reasons.update', $sample), ['reason_name' => 'Sample given', 'active' => 0, 'direction' => 'in'])->assertSessionHasNoErrors();
        $this->assertSame('out', $sample->fresh()->direction);
        $this->get(route('products.show', $this->pen))->assertDontSee('value="custom:'.$sample->id.'"', false)->assertSee('Sample given');
        $this->travel(11)->seconds();
        $record($sample, ['note' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'custom', 'amount' => 1])->assertSessionHasErrors('reason');

        // Reports count them as their own column; net still adds up.
        $this->assertStringContainsString('"Your own reasons"', $this->get(route('reports.export'))->streamedContent());
    }

    public function test_only_admins_manage_reasons(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('manager'))
            ->post(route('stock-reasons.store'), ['reason_name' => 'Gift', 'direction' => 'out'])->assertForbidden();
        $this->assertSame(0, StockReason::count());
    }
}
