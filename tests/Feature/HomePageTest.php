<?php

namespace Tests\Feature;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_guests_are_redirected_to_sign_in(): void
    {
        $this->get(route('home'))->assertRedirectToRoute('login');
    }

    public function test_the_owner_can_view_the_home_page(): void
    {
        $this->actingAs(User::factory()->make())
            ->withoutVite()
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->where('appName', config('app.name')));
    }
}
