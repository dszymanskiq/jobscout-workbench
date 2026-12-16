<?php

namespace Tests\Feature;

use App\Models\JobType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_sign_in(): void
    {
        $this->get(route('home'))->assertRedirectToRoute('login');
    }

    public function test_the_dashboard_is_empty_without_active_job_types(): void
    {
        $this->actingAs(User::factory()->make())
            ->withoutVite()
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->where('appName', config('app.name'))
                ->has('jobTypes', 0));
    }

    public function test_the_dashboard_lists_active_job_types_in_display_order(): void
    {
        $first = JobType::query()->create(['name' => 'Development', 'sort_order' => 2]);
        $second = JobType::query()->create(['name' => 'Technical writing', 'sort_order' => 1]);
        JobType::query()->create(['name' => 'Deleted type'])->delete();

        $this->actingAs(User::factory()->make())
            ->withoutVite()
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->has('jobTypes', 2)
                ->where('jobTypes.0.id', $second->id)
                ->where('jobTypes.0.name', $second->name)
                ->where('jobTypes.0.allTime', 0)
                ->where('jobTypes.0.today', 0)
                ->where('jobTypes.0.lastSearch', null)
                ->missing('jobTypes.0.criteria')
                ->missing('jobTypes.0.sources')
                ->where('jobTypes.1.id', $first->id));
    }
}
