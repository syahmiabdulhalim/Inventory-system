<?php

namespace Tests\Feature;

use App\Mail\WelcomeMail;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Each test is one mistake a person could make, and how the app stops it. */
class HumanErrorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $pen;

    private array $data = ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 4, 'price' => 2];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin)->post(route('products.store'), $this->data);
        $this->pen = Product::sole();
    }

    private function change(string $reason, int $amount, ?string $note = null)
    {
        return $this->post(route('products.movements.store', $this->pen), compact('reason', 'amount', 'note'));
    }

    public function test_sku_typos_and_lookalike_duplicates_are_refused(): void
    {
        $add = fn (array $change) => $this->post(route('products.store'), $change + $this->data);

        $add(['sku' => 'pen-1'])->assertSessionHasErrors(['sku' => 'This SKU is already used by Pen.']);
        $add(['sku' => 'PEN 2'])->assertSessionHasErrors(['sku' => 'Use letters, numbers, dots, dashes or underscores only, with no spaces.']);
        $add(['sku' => '-PEN'])->assertSessionHasErrors('sku');

        $this->pen->delete();
        $add(['sku' => 'Pen-1'])->assertSessionHasErrors(['sku' => 'This SKU is already used by Pen (deleted).']);

        $this->put(route('products.update', $this->pen), $this->data)->assertSessionHasNoErrors();
    }

    public function test_price_and_number_typos_are_refused(): void
    {
        $add = fn (array $change) => $this->post(route('products.store'), $change + ['sku' => 'PEN-2'] + $this->data);

        $add(['price' => '2.555'])->assertSessionHasErrors(['price' => 'Use at most 2 decimal places, like 12.50.']);
        $add(['price' => '1000000'])->assertSessionHasErrors(['price' => 'The price can be at most RM999,999.99. Check for an extra digit.']);
        $add(['quantity' => 1000001])->assertSessionHasErrors('quantity');
        $add(['low_stock_threshold' => -1])->assertSessionHasErrors('low_stock_threshold');
        $add(['description' => str_repeat('a', 2001)])->assertSessionHasErrors('description');
        $add(['price' => '12.50'])->assertSessionHasNoErrors();
    }

    public function test_losses_and_count_corrections_need_a_note(): void
    {
        $this->change('damaged', 1)->assertSessionHasErrors(['note' => 'Say what happened, like "dropped" or "expired".']);
        $this->change('count', 8)->assertSessionHasErrors(['note' => 'The count is different from the 10 on record. Say why, like "found behind the shelf".']);
        $this->change('count', 10)->assertSessionHasNoErrors(); // the shelf matches, nothing to explain
        $this->travel(11)->seconds();
        $this->change('count', 8, 'Two broken in the box')->assertSessionHasNoErrors();

        $this->assertSame(8, $this->quantity($this->pen));
    }

    public function test_a_double_click_saves_once(): void
    {
        $this->change('sold', 2)->assertSessionHasNoErrors();
        $this->change('sold', 2)->assertSessionHasErrors('amount');
        $this->change('received', 5)->assertSessionHasNoErrors(); // a different kind of change is fine
        $this->assertSame(13, $this->quantity($this->pen));

        $this->travel(11)->seconds();
        $this->change('sold', 2)->assertSessionHasNoErrors();
        $this->assertSame(11, $this->quantity($this->pen));
    }

    public function test_a_double_click_sends_one_transfer(): void
    {
        $north = Branch::create(['name' => 'North']);
        $send = fn () => $this->post(route('products.transfers.store', $this->pen), ['to_branch_id' => $north->id, 'transfer_amount' => 3]);

        $send()->assertSessionHasNoErrors();
        $send()->assertSessionHasErrors('transfer_amount');

        $this->assertSame([7, 3], [$this->quantity($this->pen), $this->quantity($this->pen, $north)]);
    }

    public function test_only_admins_add_people_and_they_set_their_own_password(): void
    {
        Notification::fake();
        Mail::fake();
        $this->post(route('logout'));
        $this->get('/register')->assertNotFound();
        $this->get(route('login'))->assertSee('Need an account? Ask your admin to add you.');
        $this->actingAs($this->admin);

        $this->post(route('users.store'), ['name' => 'Mei', 'email' => '  Mei@Example.com ', 'role' => 'staff', 'branch_id' => Branch::sole()->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Mei added. They were emailed a temporary password, to change when they first sign in.');
        $mei = User::where('email', 'mei@example.com')->sole();
        $this->assertTrue($mei->hasRole('staff'));
        Mail::assertSent(WelcomeMail::class, fn (WelcomeMail $mail) => $mail->hasTo('mei@example.com'));

        $this->post(route('users.store'), ['name' => 'Mei 2', 'email' => 'MEI@example.com', 'role' => 'staff', 'branch_id' => Branch::sole()->id])
            ->assertSessionHasErrorsIn('newPerson', ['email' => 'Someone already has this email.']);
        $this->post(route('users.store'), ['name' => 'Farid', 'email' => 'farid@example.com', 'role' => 'staff'])
            ->assertSessionHasErrorsIn('newPerson', 'branch_id');
        $this->post(route('users.store'), ['name' => 'Farid', 'email' => 'farid@example.com', 'role' => 'owner'])
            ->assertSessionHasErrorsIn('newPerson', 'role');

        $manager = User::factory()->create()->assignRole('manager');
        $this->actingAs($manager)->post(route('users.store'), ['name' => 'X', 'email' => 'x@example.com', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($manager)->put(route('users.update', $manager), ['role' => 'admin'])->assertForbidden();
    }

    public function test_an_admin_cannot_demote_themselves(): void
    {
        $this->put(route('users.update', $this->admin), ['role' => 'staff', 'branch_id' => Branch::sole()->id])
            ->assertSessionHasErrorsIn('person'.$this->admin->id, ['role' => 'You can\'t change your own role. Ask another admin.']);
        $this->assertTrue($this->admin->fresh()->hasRole('admin'));

        $this->put(route('users.update', $this->admin), ['role' => 'admin', 'branch_id' => Branch::sole()->id])->assertSessionHasNoErrors();
        $this->assertSame(Branch::sole()->id, $this->admin->fresh()->branch_id);
    }
}
