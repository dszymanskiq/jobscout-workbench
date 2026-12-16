<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sign_in_page_is_an_inertia_page_for_guests(): void
    {
        config(['app.name' => 'JobScout Test']);

        $this->withoutVite()
            ->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->where('appName', 'JobScout Test'));

        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_the_owner_can_sign_in_and_return_to_the_requested_page(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $intended = rtrim(route('home'), '/').'/?from=bookmark';

        $this->get($intended)->assertRedirectToRoute('login');

        $this->post(route('login.store'), ['email' => 'OWNER@example.test', 'password' => 'password'])
            ->assertRedirect($intended);

        $this->assertAuthenticatedAs($owner);
        $this->get(route('login'))->assertRedirectToRoute('home');
    }

    public function test_invalid_credentials_do_not_sign_the_owner_in(): void
    {
        $owner = User::factory()->create();

        $this->from(route('login'))
            ->post(route('login.store'), ['email' => $owner->email, 'password' => 'wrong-password'])
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
    }

    public function test_sign_in_validates_email_and_password_length(): void
    {
        $this->from(route('login'))
            ->post(route('login.store'), ['email' => 'invalid-email', 'password' => str_repeat('a', 73)])
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_repeated_sign_in_attempts_are_throttled(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))
                ->post(route('login.store'), ['email' => $owner->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['email' => __('auth.throttle', ['seconds' => 60])]);

        $this->assertGuest();

        $this->travel(61)->seconds();

        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirectToRoute('home');
        $this->assertAuthenticatedAs($owner);
    }

    public function test_signing_out_invalidates_the_session(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)
            ->withSession(['_token' => 'old-token', 'test-data' => 'old-session'])
            ->post(route('logout'))
            ->assertRedirectToRoute('login')
            ->assertSessionMissing('test-data')
            ->assertSessionHas('_token', fn (string $token) => $token !== 'old-token');

        $this->assertGuest();
        $this->get(route('home'))->assertRedirectToRoute('login');
        $this->withoutVite()->get(route('login'))->assertViewHas('page.clearHistory', true);
    }
}
