<?php

namespace Tests\Feature;

use App\Mail\PurchaseOrderMail;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Models\User;
use App\Notifications\Alert;
use App\Notifications\MorningSummary;
use App\Services\Purchasing\MorningReport;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MorningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Supplier $ali;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        $this->ali = Supplier::create(['name' => 'Ali Trading']);
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN', 'quantity' => 20, 'low_stock_threshold' => 5, 'price' => 3, 'supplier_id' => $this->ali->id]);
        $this->pen = Product::sole();
    }

    private function order(string $status, ?string $expected, array $extra = []): PurchaseOrder
    {
        return PurchaseOrder::create(['supplier_id' => $this->ali->id, 'branch_id' => $this->main->id, 'status' => $status,
            'ordered_at' => now()->subDays(10), 'expected_on' => $expected] + $extra);
    }

    private function shopDay(int $daysAgo): string
    {
        return CarbonImmutable::today(config('app.shop_timezone'))->subDays($daysAgo)->toDateString();
    }

    public function test_an_order_is_flagged_once_on_the_day_it_becomes_late(): void
    {
        $new = $this->order('ordered', $this->shopDay(1));
        $this->order('partial', $this->shopDay(2)); // flagged yesterday, reminded on day 3
        $this->order('received', $this->shopDay(1));
        $this->order('ordered', $this->shopDay(0)); // due today, not late yet

        $this->assertSame(1, app(MorningReport::class)->alertNewlyLate());
        $alert = $this->admin->notifications()->sole()->data;
        $this->assertSame($new->number().' is late', $alert['title']);
        $this->assertCount(2, app(MorningReport::class)->late());
        $this->get(route('purchase-orders.index'))->assertSee('Ordered, late');
    }

    public function test_the_summary_counts_yesterday_in_shop_time(): void
    {
        $this->travelTo(CarbonImmutable::yesterday(config('app.shop_timezone'))->setTime(23, 30));
        $this->pen->stockAt($this->main)->record('sold', 4, $this->admin);
        $this->travelBack();
        $this->pen->stockAt($this->main)->record('sold', 12, $this->admin); // today: not in it; leaves 4, at the reorder point
        $this->order('draft', null);
        $this->order('ordered', $this->shopDay(2));

        $summary = app(MorningReport::class)->summary();

        $this->assertSame(4, $summary['units']);
        $this->assertEquals(12, $summary['sales']);
        $this->assertSame(['name' => 'Main branch', 'units' => 4, 'sales' => 12.0, 'reorder' => 1, 'out' => 0], $summary['branches'][0]);
        $this->assertSame(1, $summary['drafts']);
        $this->assertSame(2, $summary['late'][0]['days']);

        $mail = (new MorningSummary($summary))->toMail($this->admin)->render();
        $this->assertStringContainsString('4 units sold, RM12.00 in sales', $mail);
        $this->assertStringContainsString('from Ali Trading to Main branch', $mail);
    }

    public function test_the_morning_job_emails_admins_and_managers_only(): void
    {
        Notification::fake();
        $manager = User::factory()->create()->assignRole('manager');
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');

        $this->artisan('inventory:morning')->assertSuccessful();
        Notification::assertSentTo([$this->admin, $manager], MorningSummary::class);
        Notification::assertNotSentTo($staff, MorningSummary::class);

        Notification::fake();
        Settings::set(['alerts.morning_summary' => false]);
        $this->order('ordered', $this->shopDay(1));
        $this->artisan('inventory:morning')->assertSuccessful();
        Notification::assertNotSentTo($this->admin, MorningSummary::class);
        Notification::assertSentTo($this->admin, Alert::class); // late alerts still go to the bell
    }

    public function test_suppliers_get_a_delivery_score(): void
    {
        // Ordered 10 days ago. One came in 4 days, on time; one in 6 days, a day late; one was closed short.
        $this->order('received', now()->subDays(5)->tz(config('app.shop_timezone'))->toDateString(), ['received_at' => now()->subDays(6)]);
        $this->order('received', now()->subDays(5)->tz(config('app.shop_timezone'))->toDateString(), ['received_at' => now()->subDays(4)]);
        $this->order('closed', null);

        $score = $this->ali->load('finishedOrders')->performance();
        $this->assertSame(['orders' => 3, 'days' => 5.0, 'on_time' => 50, 'short' => 33], $score);
        $this->get(route('suppliers.index'))->assertSee('50%');
        $this->get(route('suppliers.edit', $this->ali))->assertSee('How they deliver')->assertSee('33%');
    }

    public function test_late_orders_are_raised_again_on_day_3_and_7_and_the_supplier_can_be_asked(): void
    {
        Mail::fake();
        $this->ali->update(['email' => 'orders@ali.test']);
        $line = ['product_id' => $this->pen->id, 'quantity' => 6, 'unit_cost' => 1];
        $first = $this->order('ordered', $this->shopDay(1), ['user_id' => $this->admin->id]);
        $first->lines()->create($line);
        $this->order('partial', $this->shopDay(3))->lines()->create($line + ['received' => 2]);
        ($week = $this->order('ordered', $this->shopDay(7)))->lines()->create($line);
        $this->order('ordered', $this->shopDay(5))->lines()->create($line); // between reminders

        // Asking the supplier is off until switched on.
        $this->assertSame(3, app(MorningReport::class)->alertNewlyLate());
        Mail::assertNothingSent();
        $alerts = $this->admin->notifications->pluck('data')->keyBy('title');
        $this->assertSame('critical', $alerts[$week->number().' is 7 days late']['level']);
        $this->assertStringContainsString('Call or email them', $alerts[$first->number().' is late']['body']);

        Settings::set(['alerts.chase_late' => true]);
        $this->admin->notifications()->delete();
        app(MorningReport::class)->alertNewlyLate();
        Mail::assertSent(PurchaseOrderMail::class, 1);
        Mail::assertSent(PurchaseOrderMail::class, fn (PurchaseOrderMail $mail) => $mail->late && $mail->order->is($first) && $mail->hasReplyTo($this->admin->email)
            && $mail->envelope()->subject === 'When will purchase order '.$first->number().' arrive?' && str_contains($mail->render(), 'Still to come'));
        $this->assertNotNull($first->fresh()->chased_at);
        $this->assertStringContainsString('They were emailed to ask', $this->admin->notifications()->where('data->title', $first->number().' is late')->sole()->data['body']);
        // Asked once only.
        app(MorningReport::class)->alertNewlyLate();
        Mail::assertSent(PurchaseOrderMail::class, 1);

        // By hand, from the order; only late orders, only buyers.
        $onTime = $this->order('ordered', $this->shopDay(0));
        $this->get(route('purchase-orders.index', ['tab' => 'late']))->assertSee($first->number())->assertSee('4 orders');
        $this->get(route('purchase-orders.show', $first))->assertSee('1 day late')->assertSee('Ask again');
        $this->post(route('purchase-orders.chase', $first))->assertSessionHas('status', 'Asked Ali Trading when '.$first->number().' will arrive.');
        Mail::assertSent(PurchaseOrderMail::class, 2);
        $this->post(route('purchase-orders.chase', $onTime))->assertStatus(409);
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->post(route('purchase-orders.chase', $first))->assertForbidden();
    }
}
