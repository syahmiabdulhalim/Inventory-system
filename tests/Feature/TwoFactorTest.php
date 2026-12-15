<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['branch_id' => Branch::sole()->id, 'email' => 'boss@shop.test'])->assignRole('admin');
    }

    private function code(User $user, int $stepsAhead = 0): string
    {
        $google = new Google2FA;

        return $google->oathTotp($user->fresh()->two_factor_secret, $google->getTimestamp() + $stepsAhead);
    }

    /** Sets it up through the Profile page and returns the recovery codes. */
    private function turnOn(): array
    {
        $this->actingAs($this->admin);
        $this->post(route('two-factor.enable'), ['current_password' => 'wrong'])->assertSessionHasErrorsIn('twoFactor', 'current_password');
        $this->post(route('two-factor.enable'), ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->get(route('profile.edit'))->assertSee('Scan this with the app')->assertSee('<svg', false);
        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrorsIn('twoFactor', 'code');
        $response = $this->post(route('two-factor.confirm'), ['code' => $this->code($this->admin)])->assertSessionHasNoErrors();
        $this->assertTrue($this->admin->fresh()->hasTwoFactor());

        return $response->getSession()->get('recovery_codes');
    }

    public function test_setting_up_stores_the_secret_encrypted_and_shows_recovery_codes_once(): void
    {
        $codes = $this->turnOn();
        $this->assertCount(8, $codes);
        $this->assertNotSame($this->admin->fresh()->two_factor_secret, \DB::table('users')->where('id', $this->admin->id)->value('two_factor_secret'));
        $this->get(route('profile.edit'))->assertSee('On since')->assertSee('Save these recovery codes now')->assertSee($codes[0]);
        $this->get(route('profile.edit'))->assertSee('8 recovery codes left')->assertDontSee($codes[0]);

        $this->delete(route('two-factor.disable'), ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNull($this->admin->fresh()->two_factor_secret);
    }

    public function test_sign_in_asks_for_the_code_after_the_password(): void
    {
        $codes = $this->turnOn();
        $this->post(route('logout'));
        Cache::flush(); // the code used to set up may be reused only in a test

        $this->post(route('login'), ['email' => 'boss@shop.test', 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('6-digit code');

        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('two-factor.verify'), ['code' => $this->code($this->admin)])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->admin);

        // A recovery code works once.
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'boss@shop.test', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => strtoupper($codes[0])])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'boss@shop.test', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertCount(7, $this->admin->fresh()->two_factor_recovery_codes);
    }

    public function test_guessing_codes_is_slowed_and_a_code_works_only_once(): void
    {
        $this->turnOn();
        $this->post(route('logout'));
        Cache::flush();
        $this->post(route('login'), ['email' => 'boss@shop.test', 'password' => 'password']);
        foreach (range(1, 5) as $try) {
            $this->post(route('two-factor.verify'), ['code' => '000000']);
        }
        $this->post(route('two-factor.verify'), ['code' => $this->code($this->admin)])->assertSessionHasErrors('code');
        $this->assertStringStartsWith('Too many tries', session('errors')->first('code'));
        $this->assertGuest();

        // The same code twice: the second is refused.
        Cache::flush();
        $code = $this->code($this->admin);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'boss@shop.test', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_the_shop_can_require_it_for_people_who_change_settings(): void
    {
        Settings::set(['security.require_two_factor' => true]);
        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('dashboard'))->assertOk();

        $this->actingAs($this->admin)->get(route('products.index'))->assertRedirect(route('profile.edit').'#two-factor');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Two-step sign-in');
        $this->turnOn();
        $this->get(route('products.index'))->assertOk();
    }
}
