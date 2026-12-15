<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_error_has_its_own_page_without_system_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/_boom', fn () => throw new \RuntimeException('SQLSTATE secret detail'))->middleware('web');
        Route::get('/_busy', fn () => abort(503))->middleware('web');
        Route::get('/_slow', fn () => abort(429))->middleware('web');
        Route::get('/_gone', fn () => abort(409, 'This order can no longer be changed that way. Reload the page.'))->middleware('web');

        $this->get('/no-such-page')->assertNotFound()->assertSee("We can't find that page")->assertSee('Go to the dashboard');
        $this->get('/_boom')->assertStatus(500)->assertSee('Something broke on our side')->assertDontSee('SQLSTATE');
        $this->get('/_busy')->assertStatus(503)->assertSee('Back in a few minutes');
        $this->get('/_slow')->assertStatus(429)->assertSee('Too many tries');
        $this->get('/_gone')->assertStatus(409)->assertSee('Reload the page.');

        $this->seed(RoleSeeder::class);
        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('settings.show'))->assertForbidden()->assertSee("This isn't open to you")->assertDontSee('This action is unauthorized.');
    }

    public function test_an_expired_form_says_what_happened(): void
    {
        $this->app['env'] = 'production'; // CSRF is checked outside tests
        $this->post(route('login'), ['email' => 'a@b.test', 'password' => 'x'])->assertStatus(419)
            ->assertSee('This page waited too long')->assertSee('Sign in again');
    }
}
