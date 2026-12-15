<?php

namespace Tests\Feature;

use App\Mail\WelcomeMail;
use App\Models\Branches\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['name' => 'Boss', 'branch_id' => $this->main->id])->assignRole('admin');
    }

    /** Adds Mei and returns the temporary password from her email. */
    private function addMei(): string
    {
        Mail::fake();
        $this->actingAs($this->admin)->post(route('users.store'), ['name' => 'Mei', 'email' => 'mei@shop.test', 'role' => 'staff', 'branch_id' => $this->main->id])
            ->assertSessionHasNoErrors();
        $password = null;
        Mail::assertSent(WelcomeMail::class, function (WelcomeMail $mail) use (&$password) {
            $password = $mail->password;

            return $mail->hasTo('mei@shop.test') && str_contains($mail->render(), $mail->password) && str_contains($mail->render(), 'Main branch');
        });
        $this->post(route('logout'));

        return $password;
    }

    public function test_a_new_person_gets_a_temporary_password_and_must_choose_their_own_first(): void
    {
        $password = $this->addMei();
        $this->assertMatchesRegularExpression('/^[a-z2-9]{4}-[a-z2-9]{4}-[a-z2-9]{4}$/', $password);
        $mei = User::firstWhere('email', 'mei@shop.test');
        $this->assertNotSame($password, $mei->password); // stored hashed

        $this->post(route('login'), ['email' => 'mei@shop.test', 'password' => $password])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('password.first'));
        $this->get(route('products.index'))->assertRedirect(route('password.first'));
        $this->get(route('password.first'))->assertOk()->assertSee('Choose your password');

        $this->post(route('password.first.update'), ['password' => $password, 'password_confirmation' => $password])
            ->assertSessionHasErrors(['password' => 'Choose a new password, not the temporary one.']);
        $this->post(route('password.first.update'), ['password' => 'Mei-own-pass-2026', 'password_confirmation' => 'Mei-own-pass-2026'])
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
        $this->assertFalse($mei->fresh()->must_change_password);
        $this->assertNotNull($mei->fresh()->last_login_at);
    }

    public function test_a_temporary_password_runs_out_and_a_new_one_can_be_sent(): void
    {
        $old = $this->addMei();
        $this->travel(User::TEMP_PASSWORD_HOURS + 1)->hours();
        $this->post(route('login'), ['email' => 'mei@shop.test', 'password' => $old])
            ->assertSessionHasErrors(['email' => 'Your temporary password has run out. Ask your admin to send a new one.']);
        $this->assertGuest();

        $mei = User::firstWhere('email', 'mei@shop.test');
        $this->actingAs($this->admin)->get(route('branches.index', ['tab' => 'people']))->assertSee('Temporary password ran out');
        $this->post(route('users.temporary-password', $mei))->assertSessionHas('status', fn ($s) => str_starts_with($s, 'New temporary password made for Mei.'));
        Mail::assertSent(WelcomeMail::class, fn (WelcomeMail $mail) => $mail->again && $mail->envelope()->subject === 'Your new temporary password for '.config('app.name'));
        $this->assertTrue($mei->fresh()->password_expires_at->isFuture());
    }

    public function test_when_mail_fails_the_admin_sees_the_password_once(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('no mail server'));
        $this->actingAs($this->admin)->post(route('users.store'), ['name' => 'Farid', 'email' => 'farid@shop.test', 'role' => 'staff', 'branch_id' => $this->main->id]);
        $this->assertNotNull(User::firstWhere('email', 'farid@shop.test'));
        $password = session('temporary_password')['password'];
        $this->get(route('branches.index', ['tab' => 'people']))->assertSee('could not be sent')->assertSee($password);
        $this->get(route('branches.index', ['tab' => 'people']))->assertDontSee($password);
    }

    public function test_turning_someone_off_signs_them_out_and_stops_their_alerts(): void
    {
        $password = $this->addMei();
        $mei = User::firstWhere('email', 'mei@shop.test');
        $mei->forceFill(['must_change_password' => false])->save();
        DB::table('sessions')->insert(['id' => 'mei-phone', 'user_id' => $mei->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin)->post(route('users.deactivate', $mei))->assertSessionHas('status', 'Mei is turned off and signed out everywhere.');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $mei->id)->count());
        $this->assertSame(0, User::permission('products.view')->active()->where('id', $mei->id)->count());

        // Already signed in somewhere: out at the next click. Signing in again: refused.
        $this->actingAs($mei->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertSee('This account is turned off.');
        $this->post(route('login'), ['email' => 'mei@shop.test', 'password' => $password])
            ->assertSessionHasErrors(['email' => 'This account is turned off. Ask your admin if you need it again.']);

        $this->actingAs($this->admin)->get(route('branches.index', ['tab' => 'people']))->assertSee('Turned off')->assertSee('Turn on again');
        $this->post(route('users.reactivate', $mei))->assertSessionHasNoErrors();
        $this->assertTrue($mei->fresh()->isActive());
        $this->assertTrue($mei->fresh()->must_change_password);
    }

    public function test_nobody_turns_off_themselves_or_an_admin_without_being_one(): void
    {
        $this->actingAs($this->admin)->post(route('users.deactivate', $this->admin))->assertForbidden();
        $manager = User::factory()->create(['branch_id' => $this->main->id])->assignRole('manager');
        $manager->givePermissionTo('branches.manage');
        $this->actingAs($manager)->post(route('users.deactivate', $this->admin))->assertForbidden();
        $this->actingAs($manager)->post(route('users.temporary-password', $this->admin))->assertForbidden();
        $this->assertTrue($this->admin->fresh()->isActive());

        $other = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($other)->post(route('users.deactivate', $this->admin))->assertSessionHasNoErrors();
        $this->assertFalse($this->admin->fresh()->isActive());
    }
}
