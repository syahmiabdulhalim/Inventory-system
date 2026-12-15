<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Boss', 'branch_id' => Branch::sole()->id])->assignRole('admin');
    }

    public function test_price_settings_user_type_and_sign_in_changes_are_logged_with_who_and_what(): void
    {
        $this->post(route('login'), ['email' => $this->admin->email, 'password' => 'nope']);
        $this->post(route('login'), ['email' => $this->admin->email, 'password' => 'password']);
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN', 'quantity' => 1, 'low_stock_threshold' => 0, 'price' => 3, 'cost_price' => 1]);
        $pen = Product::sole();
        $this->put(route('products.update', $pen), ['name' => 'Pen', 'sku' => 'PEN', 'low_stock_threshold' => 0, 'price' => 3.5, 'cost_price' => 1]);
        $this->put(route('settings.update', 'marketplaces'), ['marketplaces_buffer' => 2, 'services_shopee_partner_key' => 'very-secret']);
        $staff = User::factory()->create(['name' => 'Ali', 'branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->put(route('users.update', $staff), ['role' => 'manager', 'branch_id' => Branch::sole()->id]);

        $log = fn (string $action) => AuditLog::where('action', $action)->latest('id')->first();
        $this->assertSame($this->admin->id, $log('login.failed')->user_id); // the account someone tried
        $this->assertSame($this->admin->id, $log('login')->user_id);
        $this->assertEquals(['price' => [3, 3.5]], $log('product.updated')->changes);
        $this->assertSame('Pen (PEN)', $log('product.updated')->subject);
        $settings = $log('settings.updated')->changes;
        $this->assertSame([0, 2], [(int) $settings['marketplaces.buffer'][0], (int) $settings['marketplaces.buffer'][1]]);
        $this->assertSame(['(hidden)', '(changed)'], $settings['services.shopee.partner_key']);
        $this->assertStringNotContainsString('very-secret', AuditLog::pluck('changes')->toJson());
        $this->assertSame(['user_type' => ['staff', 'manager']], $log('user.role')->changes);

        $this->get(route('settings.show', 'activity'))->assertOk()
            ->assertSeeInOrder(['Gave a user type', 'Ali', 'Changed settings', 'Changed product', 'Price', 'RM3.00 → RM3.50', 'Signed in', 'Wrong password']);
        $this->get(route('settings.show', ['activity', 'search' => 'Pen']))->assertSee('Changed product')->assertDontSee('Gave a user type');

        // Only people who can change settings see it; nobody can change it.
        $this->actingAs($staff->fresh())->get(route('settings.show', 'activity'))->assertForbidden();
        $this->assertFalse(collect(app('router')->getRoutes())->contains(fn ($route) => str_contains($route->uri(), 'activity') && ! in_array('GET', $route->methods())));
    }

    public function test_old_entries_are_cleared_after_two_years(): void
    {
        AuditLog::record('login', 'old');
        AuditLog::query()->update(['created_at' => now()->subDays(AuditLog::KEEP_DAYS + 1)]);
        AuditLog::record('login', 'new');
        $this->artisan('schedule:test', ['--name' => 'prune-activity-log'])->assertSuccessful();
        $this->assertSame(['new'], AuditLog::pluck('subject')->all());
    }
}
