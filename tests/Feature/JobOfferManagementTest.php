<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Enums\JobOfferReviewStatus;
use App\Jobs\DraftApplicationAnswers;
use App\Models\JobOffer;
use App\Models\JobType;
use App\Models\User;
use App\Services\CodingAgentRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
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

    public function test_an_owner_can_skip_an_offer_and_undo_the_decision(): void
    {
        $owner = User::factory()->create();
        $offer = $this->offerFor($owner, JobType::create(['name' => 'Development']), 'Engineer');
        $index = route('job-offers.index');
        $review = route('job-offers.review.update', $offer);
        $show = route('job-offers.show', $offer);

        $this->actingAs(User::factory()->create())
            ->patch($review, ['review_status' => 'skipped'])->assertForbidden();

        $this->actingAs($owner)->patchJson($review, ['review_status' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('review_status');
        $this->assertSame(JobOfferReviewStatus::Incoming, $offer->refresh()->review_status);

        $this->from($index)->patch($review, ['review_status' => 'skipped'])->assertRedirect($index);
        $this->get($index)->assertInertia(fn (Assert $page) => $page->where('offers.data.0.reviewStatus', 'skipped'));
        $this->get($show)->assertInertia(fn (Assert $page) => $page->where('offer.reviewStatus', 'skipped'));

        $this->from($show)->patch($review, ['review_status' => 'incoming'])->assertRedirect($show);
        $this->assertSame(JobOfferReviewStatus::Incoming, $offer->refresh()->review_status);
        $this->assertDatabaseCount('job_application_events', 0);
    }

    public function test_offers_can_be_filtered_by_review_status_and_sorted_by_id(): void
    {
        $owner = User::factory()->create();
        $type = JobType::create(['name' => 'Development']);
        $first = $this->offerFor($owner, $type, 'Frontend engineer');
        $second = $this->offerFor($owner, $type, 'Backend engineer');
        $first->update(['admitted_at' => now()->addDay()]);
        $second->applicationEvents()->create(['sent' => true]);
        $index = route('job-offers.index');

        $this->actingAs($owner)->get($index)->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'desc')
            ->where('offers.data.0.id', $second->id)
            ->where('offers.data.1.id', $first->id)
        );
        $this->get(route('job-offers.index', ['sort' => 'asc']))->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'asc')
            ->where('offers.data.0.id', $first->id)
            ->where('offers.data.1.id', $second->id)
        );

        $review = route('job-offers.review.update', $second);
        foreach (JobOfferReviewStatus::cases() as $status) {
            $this->from($index)->patch($review, ['review_status' => $status->value])->assertRedirect($index);
            $this->get(route('job-offers.index', ['review_status' => $status->value, 'application' => 'sent']))
                ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)
                    ->where('offers.data.0.id', $second->id)
                    ->where('offers.data.0.reviewStatus', $status->value)
                );
        }

        $this->get(route('job-offers.index', ['review_status' => 'skipped', 'application' => 'sent']))
            ->assertInertia(fn (Assert $page) => $page->has('offers.data', 0));
        $this->patchJson($review, ['review_status' => 'interested'])
            ->assertUnprocessable()->assertJsonValidationErrors('review_status');
        $this->getJson(route('job-offers.index', ['sort' => 'title', 'review_status' => 'interested']))
            ->assertUnprocessable()->assertJsonValidationErrors(['sort', 'review_status']);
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

    public function test_status_filter_groups_each_offer_once_and_keeps_closed_applications_in_applied(): void
    {
        $owner = User::factory()->create();
        $type = JobType::create(['name' => 'Development']);
        $review = $this->offerFor($owner, $type, 'Review');
        $planned = $this->offerFor($owner, $type, 'Planned');
        $skipped = $this->offerFor($owner, $type, 'Skipped');
        $closed = $this->offerFor($owner, $type, 'Closed');
        $applied = $this->offerFor($owner, $type, 'Applied with an outcome');
        $closed->update(['review_status' => JobOfferReviewStatus::Archived]);
        $skipped->update(['review_status' => JobOfferReviewStatus::Skipped]);
        $applied->update(['review_status' => JobOfferReviewStatus::Archived]);
        $applied->applicationEvents()->create(['sent' => true]);
        $planned->applicationEvents()->create(['sent' => true]);
        $planned->applicationEvents()->create(['sent' => false]);

        $application = route('job-offers.application.update', $planned);
        $show = route('job-offers.show', $planned);
        $this->actingAs($owner)->from($show)
            ->patch($application, ['sent' => false, 'status' => 'to_apply'])->assertRedirect($show);

        foreach ([
            'to_review' => $review,
            'to_apply' => $planned,
            'applied' => $applied,
            'skipped' => $skipped,
            'closed' => $closed,
        ] as $status => $offer) {
            $this->get(route('job-offers.index', ['status' => $status]))
                ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)
                    ->where('offers.data.0.id', $offer->id)
                    ->where('offers.data.0.status', $status));
        }

        $this->patch($application, ['sent' => true])->assertRedirect();
        $this->get($show)->assertInertia(fn (Assert $page) => $page->where('offer.status', 'applied'));
        $this->patch($application, ['sent' => false])->assertRedirect();
        $this->get($show)->assertInertia(fn (Assert $page) => $page->where('offer.status', 'to_apply'));
    }

    public function test_rate_and_notes_are_saved_with_the_sent_event(): void
    {
        $owner = User::factory()->create();
        $offer = $this->offerFor($owner, JobType::create(['name' => 'Development']), 'Engineer');
        $update = route('job-offers.application.update', $offer);
        $show = route('job-offers.show', $offer);
        $details = ['proposed_rate' => '150 PLN/hour net', 'notes' => "Sent through the company website.\nFollow up on Friday."];

        $this->actingAs($owner)->patchJson($update, [
            'sent' => true,
            'proposed_rate' => str_repeat('a', 256),
            'notes' => str_repeat('a', 4001),
        ])->assertUnprocessable()->assertJsonValidationErrors(['proposed_rate', 'notes']);
        $this->assertDatabaseCount('job_application_events', 0);

        $this->from($show)->patch($update, ['sent' => true, ...$details])->assertRedirect($show);
        $this->patch($update, ['sent' => true, 'notes' => 'Duplicate click'])->assertRedirect($show);
        $this->assertDatabaseCount('job_application_events', 1);
        $this->patch($update, ['sent' => false, ...$details])->assertRedirect($show);

        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('offer.sentAt', null)
            ->has('applicationHistory', 2)
            ->where('applicationHistory.0.proposedRate', null)
            ->where('applicationHistory.0.notes', null)
            ->where('applicationHistory.1.proposedRate', $details['proposed_rate'])
            ->where('applicationHistory.1.notes', $details['notes'])
        );
    }

    public function test_status_select_changes_review_and_application_history_together(): void
    {
        $owner = User::factory()->create();
        $offer = $this->offerFor($owner, JobType::create(['name' => 'Development']), 'Engineer');
        $application = route('job-offers.application.update', $offer);
        $show = route('job-offers.show', $offer);

        $this->actingAs($owner)->from($show);
        $this->patchJson($application, ['sent' => false, 'status' => 'applied'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patch($application, ['sent' => false, 'status' => 'to_apply'])->assertRedirect($show);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('offer.status', 'to_apply')->has('applicationHistory', 0));

        $this->patch($application, ['sent' => true, 'proposed_rate' => '150 PLN/hour'])->assertRedirect($show);
        $this->patch($application, ['sent' => false, 'status' => 'closed'])->assertRedirect($show);
        $this->patch($application, ['sent' => false, 'status' => 'closed'])->assertRedirect($show);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('offer.status', 'closed')
            ->has('applicationHistory', 2)
            ->where('applicationHistory.0.sent', false)
            ->where('applicationHistory.1.sent', true)
            ->where('applicationHistory.1.proposedRate', '150 PLN/hour'));
    }

    public function test_drafting_and_revising_answers_preserves_a_saved_draft_on_failure(): void
    {
        Queue::fake();
        $profile = 'Built a private billing API in Laravel.';
        $questions = ['Describe your Laravel experience.', 'What is your Kubernetes experience?'];
        $answers = ['I built a billing API in Laravel.', null];
        $revision = 'Make the first answer shorter.';
        $revisedAnswers = ['I built a Laravel billing API.', null];
        $owner = User::factory()->create();
        $offer = $this->offerFor($owner, JobType::create(['name' => 'Development']), 'Engineer');
        $offer->update(['evidence' => [
            ...$offer->evidence,
            'application' => ['status' => 'interactive_button', 'url' => null, 'questions' => $questions],
        ]]);
        $action = route('job-offers.application-answers.store', $offer);
        $show = route('job-offers.show', $offer);
        $this->fakeQueueWorker(CodingAgent::Codex);
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex, 'agent_model' => 'codex-example']);

        $this->actingAs(User::factory()->create())->post($action)->assertForbidden();
        $this->actingAs($owner)->from($show)->post($action)->assertSessionHasErrors('applicationAnswers');
        Queue::assertNothingPushed();

        $owner->update(['application_profile' => $profile]);
        $this->post($action, ['revision_instructions' => $revision])->assertSessionHasErrors('revision_instructions');
        $this->post($action, ['revision_instructions' => str_repeat('a', 2001)])
            ->assertSessionHasErrors('revision_instructions')
            ->assertSessionMissing('_old_input.revision_instructions');
        Queue::assertNothingPushed();

        $this->post($action)->assertRedirect($show);
        $this->post($action)->assertRedirect($show);
        $job = Queue::pushed(DraftApplicationAnswers::class)->sole();
        $this->assertStringNotContainsString($profile, serialize($job));
        $this->get($show)->assertInertia(fn (Assert $page) => $page->where('applicationAnswers.drafting', true));

        $expectedRevision = null;
        $runner = $this->mock(CodingAgentRunner::class, function ($mock) use ($profile, $questions, $answers, $revisedAnswers, &$expectedRevision) {
            $mock->shouldReceive('run')->times(3)
                ->withArgs(function (CodingAgent $agent, string $prompt, float $deadline, bool $browse, ?string $model) use ($profile, $questions, $answers, &$expectedRevision) {
                    $data = json_decode(Str::afterLast($prompt, "\n\n"), true);
                    $this->assertSame($profile, $data['applicant_profile']);
                    $this->assertSame($questions, $data['questions']);
                    $this->assertSame($expectedRevision, $data['revision_instructions'] ?? null);
                    $this->assertSame($expectedRevision === null ? null : $answers, $data['previous_answers'] ?? null);

                    return $agent === CodingAgent::Codex && ! $browse && $model === 'codex-example';
                })->andReturn(['answers' => $answers], ['answers' => ['Incomplete draft']], ['answers' => $revisedAnswers]);
        });
        $job->handle($runner);

        $this->assertStringNotContainsString($answers[0], $offer->refresh()->getRawOriginal('application_answer_draft'));
        $this->assertArrayNotHasKey('application_answer_draft', $offer->toArray());
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('applicationAnswers.answers', $answers)
            ->where('applicationAnswers.drafting', false)
            ->where('applicationAnswers.error', null));

        $expectedRevision = $revision;
        $this->post($action, ['revision_instructions' => $revision])->assertRedirect($show);
        $this->post($action, ['revision_instructions' => 'A different request while drafting.'])->assertRedirect($show);
        Queue::assertPushed(DraftApplicationAnswers::class, 2);
        $this->assertStringNotContainsString($revision, $offer->refresh()->getRawOriginal('application_answer_draft'));
        $this->assertStringNotContainsString($revision, serialize(Queue::pushed(DraftApplicationAnswers::class)->last()));
        Queue::pushed(DraftApplicationAnswers::class)->last()->handle($runner);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('applicationAnswers.answers', $answers)
            ->where('applicationAnswers.error', 'Codex did not return one answer per question.'));

        $this->post($action, ['revision_instructions' => $revision])->assertRedirect($show);
        Queue::pushed(DraftApplicationAnswers::class)->last()->handle($runner);
        $this->assertArrayNotHasKey('revision_instructions', $offer->refresh()->application_answer_draft);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('applicationAnswers.answers', $revisedAnswers)
            ->where('applicationAnswers.drafting', false)
            ->where('applicationAnswers.error', null));
        $this->assertDatabaseCount('job_application_events', 0);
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
