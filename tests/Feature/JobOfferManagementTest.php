<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Models\JobOffer;
use App\Models\JobType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JobOfferManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_filters_owned_offers_and_keeps_offers_for_deleted_job_types(): void
    {
        $owner = User::factory()->create();
        $development = JobType::create(['name' => 'Development']);
        $writing = JobType::create(['name' => 'Writing']);
        $offer = $this->offerFor($owner, $development, 'Backend engineer');
        $this->offerFor($owner, $writing, 'Backend writer');
        $this->offerFor(User::factory()->create(), $development, 'Backend architect');
        $development->delete();

        $this->get(route('job-offers.index'))->assertRedirectToRoute('login');

        $this->actingAs($owner)->get(route('job-offers.index', ['q' => 'Example company', 'job_type' => $development->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('offers/Index')
                ->has('jobTypes', 2)
                ->has('offers.data', 1)
                ->where('offers.data.0.id', $offer->id)
                ->where('offers.data.0.jobType.name', 'Development')
                ->where('offers.data.0.sentAt', null)
            );

        $this->get(route('job-offers.index', ['q' => 'writer']))
            ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)
                ->where('offers.data.0.title', 'Backend writer')
            );
    }

    public function test_offer_details_and_application_updates_are_owner_only(): void
    {
        $owner = User::factory()->create();
        $offer = $this->offerFor($owner, JobType::create(['name' => 'Development']), 'Engineer');

        $this->actingAs(User::factory()->create())
            ->get(route('job-offers.show', $offer))->assertForbidden();
        $this->patch(route('job-offers.application.update', $offer), ['sent' => true])->assertForbidden();

        $this->actingAs($owner)->get(route('job-offers.show', $offer))
            ->assertInertia(fn (Assert $page) => $page->component('offers/Show')
                ->where('offer.fit', 'Experience building APIs')
                ->where('offer.followUp', 'Confirm office frequency')
                ->has('applicationHistory', 0)
            );
        $this->patchJson(route('job-offers.application.update', $offer), ['sent' => 'yes'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sent');
        $this->assertDatabaseCount('job_application_events', 0);
    }

    public function test_marking_sent_and_undoing_it_is_idempotent_and_preserves_history(): void
    {
        $owner = User::factory()->create();
        $offer = $this->offerFor($owner, JobType::create(['name' => 'Development']), 'Engineer');
        $show = route('job-offers.show', $offer);
        $update = route('job-offers.application.update', $offer);
        $evidence = $offer->refresh()->evidence;

        $this->actingAs($owner);
        foreach ([true, true] as $sent) {
            $this->from($show)->patch($update, ['sent' => $sent])->assertRedirect($show);
        }

        $this->assertDatabaseCount('job_application_events', 1);
        $this->get(route('job-offers.index', ['application' => 'sent']))
            ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)->where('offers.data.0.id', $offer->id));
        $this->get(route('job-offers.index', ['application' => 'unsent']))
            ->assertInertia(fn (Assert $page) => $page->has('offers.data', 0));

        foreach ([false, false] as $sent) {
            $this->from($show)->patch($update, ['sent' => $sent])->assertRedirect($show);
        }

        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('offer.sentAt', null)
            ->has('applicationHistory', 2)
            ->where('applicationHistory.0.sent', false)
            ->where('applicationHistory.1.sent', true)
        );
        $this->get(route('job-offers.index', ['application' => 'unsent']))
            ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)->where('offers.data.0.id', $offer->id));
        $this->get(route('job-offers.index', ['application' => 'sent']))
            ->assertInertia(fn (Assert $page) => $page->has('offers.data', 0));
        $this->assertSame($evidence, $offer->refresh()->evidence);
    }

    public function test_filtered_pages_move_back_when_the_last_row_is_marked_sent(): void
    {
        $owner = User::factory()->create();
        $type = JobType::create(['name' => 'Development']);
        $oldest = $this->offerFor($owner, $type, 'Engineer 0');

        foreach (range(1, 15) as $number) {
            $this->offerFor($owner, $type, "Engineer {$number}");
        }

        $pageTwo = route('job-offers.index', ['application' => 'unsent', 'page' => 2]);
        $this->actingAs($owner)->get($pageTwo)
            ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)
                ->where('offers.data.0.id', $oldest->id)
                ->where('offers.meta.total', 16)
                ->where('offers.links.prev', route('job-offers.index', ['application' => 'unsent', 'page' => 1]))
            );
        $this->from($pageTwo)->patch(route('job-offers.application.update', $oldest), ['sent' => true])
            ->assertRedirect($pageTwo);
        $this->get($pageTwo)->assertRedirectToRoute('job-offers.index', ['application' => 'unsent', 'page' => 1]);
    }

    private function offerFor(User $owner, JobType $type, string $title): JobOffer
    {
        $run = $type->searchRuns()->create([
            'user_id' => $owner->id,
            'agent' => CodingAgent::Codex,
            'max_results' => 3,
            'profile' => ['name' => $type->name],
            'sources' => [],
        ]);

        return $run->offers()->create([
            'job_type_id' => $type->id,
            'title' => $title,
            'employer' => 'Example Company',
            'listing_url' => $url = "https://board.example/jobs/{$run->id}",
            'url_hash' => hash('sha256', $url),
            'evidence' => [
                'fit' => 'Experience building APIs',
                'follow_up' => 'Confirm office frequency',
                'application' => ['status' => 'interactive_button', 'url' => null],
            ],
            'admitted_at' => now(),
        ]);
    }
}
