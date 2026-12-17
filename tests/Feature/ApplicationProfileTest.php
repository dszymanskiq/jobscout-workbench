<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApplicationProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_applicant_profile_is_private_to_the_owner_and_can_be_cleared(): void
    {
        $route = route('settings.application-profile.update');
        $this->put($route)->assertRedirectToRoute('login');

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $text = "Built a Laravel billing API.\nPortfolio https://portfolio.example/billing";

        $this->actingAs($owner)->withoutVite()->put($route, [
            'application_profile' => $text,
            'user_id' => $otherUser->id,
        ])->assertRedirectToRoute('settings.edit');

        $owner->refresh();
        $this->assertSame($text, $owner->application_profile);
        $this->assertNotSame($text, $owner->getRawOriginal('application_profile'));
        $this->assertArrayNotHasKey('application_profile', $owner->toArray());

        $this->get(route('settings.edit'))
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('page.encryptHistory', true)
            ->assertInertia(fn (Assert $page) => $page->where('applicationProfile', $text));
        $this->get(route('job-offers.index'))
            ->assertInertia(fn (Assert $page) => $page->missing('applicationProfile'));
        $this->actingAs($otherUser)->get(route('settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('applicationProfile', null));

        $this->actingAs($owner)->put($route, ['application_profile' => ''])
            ->assertRedirectToRoute('settings.edit');
        $this->assertNull($owner->fresh()->application_profile);
    }

    public function test_invalid_profiles_keep_the_saved_text_and_leave_it_out_of_the_session(): void
    {
        $owner = User::factory()->create(['application_profile' => 'Built a billing API.']);

        $this->actingAs($owner)->from(route('settings.edit'))
            ->put(route('settings.application-profile.update'), ['application_profile' => str_repeat('a', 8001)])
            ->assertSessionHasErrors('application_profile')
            ->assertSessionMissing('_old_input.application_profile');

        $this->assertSame('Built a billing API.', $owner->fresh()->application_profile);
    }
}
