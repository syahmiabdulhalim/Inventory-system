<?php

namespace Tests\Feature;

use App\Mail\PurchaseOrderMail;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Supplier $supplier;

    private Product $pen;

    private Product $ink;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        $this->post(route('suppliers.store'), ['name' => 'Ali Trading', 'phone' => '+60 12-345 6789']);
        $this->supplier = Supplier::sole();
        foreach ([['Pen', 'PEN-1', 2, 5, 1.2], ['Ink', 'INK-1', 10, 3, null]] as [$name, $sku, $qty, $reorder, $cost]) {
            $this->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'quantity' => $qty, 'low_stock_threshold' => $reorder, 'price' => 3, 'cost_price' => $cost, 'supplier_id' => $this->supplier->id]);
        }
        [$this->pen, $this->ink] = [Product::firstWhere('sku', 'PEN-1'), Product::firstWhere('sku', 'INK-1')];
    }

    private function order(array $lines, array $extra = []): PurchaseOrder
    {
        $this->travel(11)->seconds(); // past the double-click guard
        $this->post(route('purchase-orders.store'), $extra + ['supplier_id' => $this->supplier->id, 'branch_id' => $this->main->id, 'action' => 'order', 'lines' => $lines])
            ->assertSessionHasNoErrors();

        return PurchaseOrder::latest('id')->first();
    }

    public function test_suppliers_are_checked_for_typos_and_kept_when_removed(): void
    {
        $this->post(route('suppliers.store'), ['name' => ' ali trading '])->assertSessionHasErrors(['name' => 'There is already a supplier with this name.']);
        $this->post(route('suppliers.store'), ['name' => 'Bee', 'phone' => 'call me'])->assertSessionHasErrors('phone');
        $this->post(route('suppliers.store'), ['name' => 'Bee', 'email' => 'bee@'])->assertSessionHasErrors('email');
        $this->get(route('suppliers.index'))->assertSee('Ali Trading')->assertSee('+60 12-345 6789');

        $order = $this->order([['product_id' => $this->pen->id, 'quantity' => 5, 'unit_cost' => 1]]);
        $this->delete(route('suppliers.destroy', $this->supplier))->assertSessionHasErrors('supplier');

        $this->post(route('purchase-orders.status', $order), ['to' => 'cancelled']);
        $this->delete(route('suppliers.destroy', $this->supplier))->assertSessionHasNoErrors();
        $this->assertNull($this->pen->fresh()->supplier_id);
        $this->get(route('purchase-orders.show', $order))->assertOk()->assertSee('Ali Trading');
    }

    public function test_reorder_list_becomes_an_order_with_suggested_amounts(): void
    {
        // Pen: 2 in stock, reorder at 5, so 5 x 2 - 2 = 8. Ink is fine and left out.
        $this->get(route('products.index', ['reorder' => 1]))->assertSee('Order these');
        $page = $this->get(route('purchase-orders.create', ['reorder' => 1]))->assertOk();
        $page->assertViewHas('lines', fn ($lines) => $lines->all() === [['product_id' => $this->pen->id, 'quantity' => 8, 'unit_cost' => $this->pen->cost_price]])
            ->assertSee('<option value="'.$this->supplier->id.'" selected>', false);
    }

    public function test_orders_refuse_mistakes(): void
    {
        $base = ['supplier_id' => $this->supplier->id, 'branch_id' => $this->main->id];
        $this->post(route('purchase-orders.store'), $base + ['lines' => []])->assertSessionHasErrors(['lines' => 'Add at least one item.']);
        $this->post(route('purchase-orders.store'), $base + ['lines' => [
            ['product_id' => $this->pen->id, 'quantity' => 1, 'unit_cost' => 1], ['product_id' => $this->pen->id, 'quantity' => 2, 'unit_cost' => 1],
        ]])->assertSessionHasErrors('lines.1.product_id');
        $this->post(route('purchase-orders.store'), $base + ['expected_on' => now()->subDay()->toDateString(), 'lines' => [['product_id' => $this->pen->id, 'quantity' => 0, 'unit_cost' => 1.234]]])
            ->assertSessionHasErrors(['expected_on', 'lines.0.quantity', 'lines.0.unit_cost']);
        $this->assertSame(0, PurchaseOrder::count());

        // Saved as a draft unless "mark as ordered" was pressed; a second click right after is refused.
        $this->post(route('purchase-orders.store'), $base + ['lines' => [['product_id' => $this->pen->id, 'quantity' => 1, 'unit_cost' => 1]]]);
        $this->assertSame('draft', PurchaseOrder::sole()->status);
        $this->post(route('purchase-orders.store'), $base + ['lines' => [['product_id' => $this->pen->id, 'quantity' => 1, 'unit_cost' => 1]]])
            ->assertSessionHasErrors('supplier_id');
        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_receiving_adds_stock_at_the_order_branch_in_parts_and_sets_cost(): void
    {
        $north = Branch::create(['name' => 'North']);
        $order = $this->order([['product_id' => $this->pen->id, 'quantity' => 10, 'unit_cost' => 1.5], ['product_id' => $this->ink->id, 'quantity' => 4, 'unit_cost' => 2]],
            ['branch_id' => $north->id, 'note' => 'Back door']);
        $penLine = $order->lines->firstWhere('product_id', $this->pen->id);
        $inkLine = $order->lines->firstWhere('product_id', $this->ink->id);
        $this->assertSame('PO-'.str_pad($order->id, 6, '0', STR_PAD_LEFT), $order->number());
        $this->get(route('products.show', $this->pen))->assertDontSee('on order'); // looking at Main, ordered for North

        $this->post(route('purchase-orders.receive', $order), ['receive' => [$penLine->id => 11]])->assertSessionHasErrors("receive.{$penLine->id}");
        $this->post(route('purchase-orders.receive', $order), ['receive' => [$penLine->id => 0]])->assertSessionHasErrors('receive');

        $this->post(route('purchase-orders.receive', $order), ['receive' => [$penLine->id => 6], 'note' => 'DO-77'])->assertSessionHasNoErrors();
        $this->assertSame(6, $this->quantity($this->pen, $north));
        $this->assertSame(2, $this->quantity($this->pen), 'Main is untouched.');
        $this->assertEquals(1.5, $this->pen->fresh()->cost_price);
        $this->assertSame('partial', $order->fresh()->status);
        $this->assertSame($order->number().' DO-77', $this->pen->movements()->latest('id')->value('note'));

        // Once something arrived, the order can't be edited or cancelled, only closed short.
        $this->get(route('purchase-orders.edit', $order))->assertStatus(409);
        $this->post(route('purchase-orders.status', $order), ['to' => 'cancelled'])->assertStatus(409);

        $this->post(route('purchase-orders.receive', $order), ['receive' => [$penLine->id => 4, $inkLine->id => 4]]);
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame(10, $this->quantity($this->pen, $north));
        $this->post(route('purchase-orders.receive', $order), ['receive' => [$penLine->id => 1]])->assertStatus(409);
    }

    public function test_closing_short_and_what_is_on_order(): void
    {
        $order = $this->order([['product_id' => $this->pen->id, 'quantity' => 10, 'unit_cost' => 1]], ['expected_on' => today()->toDateString()]);
        $this->get(route('products.show', $this->pen))->assertSee('10 on order');

        $this->post(route('purchase-orders.receive', $order), ['receive' => [$order->lines->first()->id => 3]]);
        $this->get(route('products.show', $this->pen))->assertSee('7 on order');
        $this->travel(2)->days();
        $this->get(route('purchase-orders.index'))->assertSee('Part received, late');

        $this->post(route('purchase-orders.status', $order), ['to' => 'closed'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $order->fresh()->status);
        $this->get(route('products.show', $this->pen))->assertDontSee('on order');
        $this->get(route('purchase-orders.index', ['tab' => 'received']))->assertSee($order->number());
        $this->get(route('purchase-orders.index', ['search' => 'ali']))->assertDontSee($order->number()); // open tab only
        $this->get(route('purchase-orders.index', ['tab' => 'all', 'search' => (string) $order->id]))->assertSee($order->number());
    }

    public function test_staff_see_and_receive_only_their_branch_orders(): void
    {
        $north = Branch::create(['name' => 'North']);
        $ours = $this->order([['product_id' => $this->pen->id, 'quantity' => 2, 'unit_cost' => 1]]);
        $theirs = $this->order([['product_id' => $this->pen->id, 'quantity' => 2, 'unit_cost' => 1]], ['branch_id' => $north->id]);
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->flushSession(); // drop the admin's "saved" message
        $this->actingAs($staff);

        $this->get(route('purchase-orders.index'))->assertSee($ours->number())->assertDontSee($theirs->number())->assertDontSee('New order');
        $this->get(route('purchase-orders.show', $theirs))->assertNotFound();
        $this->post(route('purchase-orders.receive', $theirs), ['receive' => [$theirs->lines->first()->id => 1]])->assertNotFound();
        $this->get(route('purchase-orders.create'))->assertForbidden();
        $this->post(route('purchase-orders.status', $ours), ['to' => 'cancelled'])->assertForbidden();
        $this->get(route('suppliers.index'))->assertForbidden();

        $this->post(route('purchase-orders.receive', $ours), ['receive' => [$ours->lines->first()->id => 2]])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->quantity($this->pen));
        $this->assertSame('received', $ours->fresh()->status);
    }

    public function test_the_supplier_gets_a_pdf(): void
    {
        $order = $this->order([['product_id' => $this->pen->id, 'quantity' => 2, 'unit_cost' => 1]]);

        $response = $this->get(route('purchase-orders.pdf', $order))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString($order->number().'.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_ordering_emails_the_pdf_to_the_supplier_when_ticked(): void
    {
        Mail::fake();
        $line = [['product_id' => $this->pen->id, 'quantity' => 4, 'unit_cost' => 1]];

        // No email on the supplier: ordered all the same, with a note why nothing went.
        $this->post(route('purchase-orders.store'), ['supplier_id' => $this->supplier->id, 'branch_id' => $this->main->id, 'action' => 'order', 'email' => 1, 'lines' => $line])
            ->assertSessionHasErrors(['email' => 'Ali Trading has no email address. Add one to the supplier, or send the PDF yourself.']);
        $this->assertSame('ordered', PurchaseOrder::sole()->status);
        Mail::assertNothingSent();

        $this->supplier->update(['email' => 'orders@ali.test']);
        $this->order($line); // not ticked
        Mail::assertNothingSent();

        $draft = $this->order($line, ['action' => 'draft']);
        $this->post(route('purchase-orders.status', $draft), ['to' => 'ordered', 'email' => 1])->assertSessionHasNoErrors()
            ->assertSessionHas('status', $draft->number().' marked as ordered. Emailed to orders@ali.test.');
        Mail::assertSent(PurchaseOrderMail::class, fn (PurchaseOrderMail $mail) => $mail->hasTo('orders@ali.test') && $mail->hasReplyTo($this->admin->email)
            && $mail->order->is($draft) && count($mail->attachments()) === 1);
        $this->assertSame('orders@ali.test', $draft->fresh()->emailed_to);
        $this->get(route('purchase-orders.show', $draft))->assertSee('Emailed to orders@ali.test')->assertSee('Send again');

        $this->post(route('purchase-orders.email', $draft))->assertSessionHas('status', $draft->number().' emailed to orders@ali.test.');
        Mail::assertSentCount(2);
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->post(route('purchase-orders.email', $draft))->assertForbidden();
    }
}
