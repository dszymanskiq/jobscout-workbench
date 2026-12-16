<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CoverLetterInstructionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructions_are_private_to_the_owner_and_can_be_cleared(): void
    {
        $route = route('settings.instructions.update');
        $this->put($route)->assertRedirectToRoute('login');

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $text = "Use a concise tone.\nMention the dashboard project.";

        $this->actingAs($owner)->withoutVite()->put($route, [
            'cover_letter_instructions' => $text,
            'user_id' => $otherUser->id,
        ])->assertRedirectToRoute('settings.edit');

        $owner->refresh();
        $this->assertSame($text, $owner->cover_letter_instructions);
        $this->assertNotSame($text, $owner->getRawOriginal('cover_letter_instructions'));
        $this->assertArrayNotHasKey('cover_letter_instructions', $owner->toArray());
        $this->assertDatabaseCount('search_settings', 0);

        $this->get(route('settings.edit'))
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('page.encryptHistory', true)
            ->assertInertia(fn (Assert $page) => $page->where('coverLetterInstructions', $text));

        $this->actingAs($otherUser)->get(route('settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('coverLetterInstructions', null));

        $this->actingAs($owner)->put($route, ['cover_letter_instructions' => ''])
            ->assertRedirectToRoute('settings.edit');

        $this->assertNull($owner->fresh()->cover_letter_instructions);
    }

    public function test_validation_keeps_the_saved_instructions_and_does_not_flash_the_submission(): void
    {
        $owner = User::factory()->create();
        $route = route('settings.instructions.update');

        $this->actingAs($owner)->from(route('settings.edit'))
            ->put($route, ['cover_letter_instructions' => 'Use short paragraphs.'])
            ->assertSessionHasNoErrors();

        $this->put($route, ['cover_letter_instructions' => str_repeat('a', 4001)])
            ->assertSessionHasErrors('cover_letter_instructions')
            ->assertSessionMissing('_old_input.cover_letter_instructions');

        $this->assertSame('Use short paragraphs.', $owner->fresh()->cover_letter_instructions);
    }
}
