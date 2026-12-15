<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use App\Notifications\LowStock;
use App\Services\Channels\ShopeeClient;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Siti Aminah'])->assignRole('admin');
        $this->actingAs($this->admin)->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 4, 'price' => 2]);
        $this->pen = Product::sole();
    }

    private function save(string $module, array $values)
    {
        return $this->put(route('settings.update', $module), $values);
    }

    public function test_only_admins_open_settings_and_every_module_has_a_tab(): void
    {
        foreach (Settings::MODULES as $module => $label) {
            // User types has its own forms instead of the settings one; the activity log is only read.
            $this->get(route('settings.show', $module))->assertOk()->assertSee(match ($module) {
                'roles' => 'Add a user type',
                'activity' => 'Who changed prices',
                default => 'Save '.strtolower($label).' settings',
            });
        }
        $manager = User::factory()->create()->assignRole('manager');
        $this->actingAs($manager)->get(route('settings.show'))->assertForbidden();
        $this->actingAs($manager)->put(route('settings.update', 'stock'), ['stock_repeat_seconds' => 0])->assertForbidden();
        $this->actingAs($manager)->get(route('dashboard'))->assertDontSee(route('settings.show'));
    }

    public function test_stock_settings_change_the_double_click_guard_and_notes(): void
    {
        $this->save('stock', ['stock_repeat_seconds' => 61])->assertSessionHasErrors('stock_repeat_seconds');
        $this->save('stock', ['stock_repeat_seconds' => 0, 'stock_note_for_damaged' => 0, 'stock_note_for_count' => 1, 'stock_cycle_per_day' => 15, 'stock_cycle_every_days' => 90, 'stock_dead_after_days' => 90])
            ->assertSessionHas('status', 'Stock settings saved.');

        $sell = fn () => $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 1]);
        $sell()->assertSessionHasNoErrors();
        $sell()->assertSessionHasNoErrors(); // guard off
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'damaged', 'amount' => 1])->assertSessionHasNoErrors();
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'count', 'amount' => 3])->assertSessionHasErrors('note');
        $this->assertSame(7, $this->quantity($this->pen));
    }

    public function test_product_settings_fill_in_defaults(): void
    {
        $this->save('products', ['products_default_reorder_point' => 6, 'products_label_size' => 'roll']);

        $this->get(route('products.create'))->assertSeeInOrder(['for="low_stock_threshold"', 'value="6"', 'id="low_stock_threshold"'], false);
        $this->get(route('products.show', $this->pen))->assertSee('<option value="roll" selected', false);
    }

    public function test_alert_settings_choose_who_hears_and_how(): void
    {
        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->save('alerts', ['alerts_email_low_stock' => 0, 'alerts_notify_branch_staff' => 0, 'alerts_min_margin' => 20])->assertSessionHasNoErrors();

        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 6]);

        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(0, $staff->notifications()->count());
        $this->assertSame(['database'], (new LowStock($this->pen->stockAt(Branch::sole())))->via($this->admin));
    }

    public function test_marketplace_keys_are_saved_encrypted_and_never_shown(): void
    {
        config(['services.shopee.partner_id' => null, 'services.shopee.partner_key' => null]);
        $this->assertFalse(app(ShopeeClient::class)->enabled());

        $this->save('marketplaces', ['marketplaces_buffer' => 0, 'services_shopee_partner_id' => '2001', 'services_shopee_partner_key' => 'very-secret-key'])->assertSessionHasNoErrors();

        $this->assertTrue(app(ShopeeClient::class)->enabled());
        $this->assertSame('very-secret-key', config('services.shopee.partner_key'));
        $this->assertNotSame('very-secret-key', DB::table('settings')->where('key', 'services.shopee.partner_key')->value('value'));
        $this->get(route('settings.show', 'marketplaces'))->assertSee('2001')->assertDontSee('very-secret-key')->assertSee('Remove the saved one');

        // Leaving a secret empty keeps it; the remove box clears it.
        $this->save('marketplaces', ['marketplaces_buffer' => 0, 'services_shopee_partner_id' => '2001', 'services_shopee_partner_key' => '']);
        $this->assertSame('very-secret-key', Settings::get('services.shopee.partner_key'));
        $this->save('marketplaces', ['marketplaces_buffer' => 0, 'services_shopee_partner_id' => '2001', 'clear_services_shopee_partner_key' => 1]);
        $this->assertFalse(Settings::isSaved('services.shopee.partner_key'));
    }

    public function test_profile_menu_sits_beside_the_bell(): void
    {
        $this->get(route('dashboard'))->assertSeeInOrder(['Alerts, 0 unread', 'SA', 'Account menu for Siti Aminah', 'Profile', 'Settings', 'Log out']);
    }
}
