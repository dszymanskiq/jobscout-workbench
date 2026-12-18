<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import { usePollWhile } from '../../composables/usePollWhile';
import OfferStatusSelect from './OfferStatusSelect.vue';
import { applicationStatuses, employmentLabel, locationLabel, salaryLabels, webLink, type Offer } from './offer';

const props = defineProps<{
    timezone: string;
    offer: Offer;
    importedStatus: string | null;
    coverLetter: string | null;
    applicationAnswers: { answers: (string | null)[] | null; drafting: boolean; error: string | null };
    applicationHistory: {
        id: number;
        sent: boolean;
        recordedAt: string | null;
        proposedRate: string | null;
        notes: string | null;
    }[];
}>();

const languageNames = new Intl.DisplayNames(['en'], { type: 'language' });
const dateFormat = computed(() => new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: props.timezone,
}));
usePollWhile(computed(() => props.applicationAnswers.drafting), ['applicationAnswers']);
</script>

<template>
    <Head :title="offer.title" />

    <PanelLayout active="offers">
        <main class="panel-content offers-page offer-details">
            <Link href="/offers" class="back-link">← Offers</Link>

            <header class="offer-heading">
                <div>
                    <p class="muted">{{ offer.jobType?.name }}</p>
                    <h1>{{ offer.title }}</h1>
                    <p>{{ offer.employer }}</p>
                </div>
                <div class="offer-links">
                    <a class="button" :href="webLink(offer.url)" target="_blank" rel="noopener noreferrer">Open listing</a>
                    <a
                        v-if="webLink(offer.application?.url)" class="button button-primary" :href="webLink(offer.application?.url)"
                        target="_blank" rel="noopener noreferrer"
                    >Open application</a>
                </div>
            </header>

            <dl class="panel-card offer-card offer-facts">
                <div><dt>Location and work mode</dt><dd>{{ locationLabel(offer.location) || '—' }}</dd></div>
                <div><dt>Contract</dt><dd>{{ employmentLabel(offer.employmentType) || '—' }}</dd></div>
                <div><dt>Published pay</dt><dd>{{ salaryLabels(offer.salary).join(' · ') || '—' }}</dd></div>
                <div><dt>Published</dt><dd>{{ offer.published || '—' }}</dd></div>
                <div><dt>Deadline</dt><dd>{{ offer.deadline || '—' }}</dd></div>
                <div><dt>Found</dt><dd><time :datetime="offer.admittedAt">{{ dateFormat.format(new Date(offer.admittedAt)) }}</time></dd></div>
                <div><dt>Job source</dt><dd>{{ offer.source ?? '—' }}</dd></div>
                <div><dt>Status</dt><dd><OfferStatusSelect :offer="offer" /></dd></div>
                <div v-if="importedStatus"><dt>Original status</dt><dd>{{ importedStatus }}</dd></div>
                <div v-if="offer.postingLanguage"><dt>Posting language</dt><dd>{{ languageNames.of(offer.postingLanguage) }}</dd></div>
                <div><dt>Application route</dt><dd>{{ applicationStatuses[offer.application?.status ?? ''] ?? 'Unverified' }}</dd></div>
                <div><dt>Search run</dt><dd><Link :href="`/search-runs/${offer.searchRunId}`">View search details</Link></dd></div>
            </dl>

            <section v-if="offer.fit || offer.followUp || offer.description" class="panel-card offer-card offer-evidence" aria-label="Listing evidence">
                <div v-if="offer.fit"><h2>Why it fits</h2><p>{{ offer.fit }}</p></div>
                <div v-if="offer.followUp"><h2>What to confirm</h2><p>{{ offer.followUp }}</p></div>
                <div v-if="offer.description"><h2>Listing summary</h2><p>{{ offer.description }}</p></div>
            </section>

            <section v-if="coverLetter" class="panel-card offer-card" aria-labelledby="cover-letter-heading">
                <h2 id="cover-letter-heading">Cover letter</h2>
                <p class="cover-letter-text">{{ coverLetter }}</p>
            </section>

            <section class="panel-card offer-card" aria-labelledby="application-heading">
                <div class="application-heading">
                    <h2 id="application-heading">Application</h2>
                    <p v-if="offer.status === 'applied'" aria-live="polite">
                        <template v-if="offer.sentAt">Applied on <time :datetime="offer.sentAt">{{ dateFormat.format(new Date(offer.sentAt)) }}</time></template>
                        <span v-else>Application date unknown</span>
                    </p>
                </div>
                <section v-if="offer.application?.questions?.length" class="application-questions" aria-labelledby="application-questions-heading">
                    <h3 id="application-questions-heading">Application questions</h3>
                    <ol>
                        <li v-for="(question, index) in offer.application.questions" :key="question">
                            {{ question }}
                            <p v-if="applicationAnswers.answers" class="application-answer">
                                {{ applicationAnswers.answers[index] ?? 'Your applicant profile needs more detail for this question.' }}
                            </p>
                        </li>
                    </ol>
                    <Form
                        :key="offer.id" :action="`/offers/${offer.id}/application-answers`" method="post"
                        :options="{ preserveScroll: true }" v-slot="{ processing, errors }"
                    >
                        <div v-show="!applicationAnswers.drafting" class="application-draft-actions">
                            <div v-if="applicationAnswers.answers" class="application-revision-field">
                                <label for="application-revision">Revision instructions <span>(optional)</span></label>
                                <textarea
                                    id="application-revision" name="revision_instructions" rows="2" maxlength="2000"
                                    placeholder="e.g. Shorten answer 2" :disabled="processing || applicationAnswers.drafting"
                                    :aria-invalid="Boolean(errors.revision_instructions)"
                                    :aria-describedby="errors.revision_instructions ? 'application-revision-error' : undefined"
                                ></textarea>
                            </div>
                            <button type="submit" class="button" :disabled="processing || applicationAnswers.drafting">
                                {{ applicationAnswers.answers ? 'Redraft answers' : 'Draft answers' }}
                            </button>
                        </div>
                        <p v-if="applicationAnswers.drafting" class="secondary" role="status">Drafting answers from your applicant profile…</p>
                        <p v-if="errors.revision_instructions" id="application-revision-error" class="offer-error" role="alert">
                            {{ errors.revision_instructions }}
                        </p>
                        <p v-if="errors.applicationAnswers || applicationAnswers.error" class="offer-error" role="alert">
                            {{ errors.applicationAnswers ?? applicationAnswers.error }}
                        </p>
                    </Form>
                </section>
                <details v-if="applicationHistory.length" class="application-history">
                    <summary>Application history</summary>
                    <ul>
                        <li v-for="event in applicationHistory" :key="event.id">
                            {{ event.sent ? 'Marked as applied' : 'Applied status removed' }} ·
                            <time v-if="event.recordedAt" :datetime="event.recordedAt">{{ dateFormat.format(new Date(event.recordedAt)) }}</time>
                            <span v-else>date unknown</span>
                            <dl v-if="event.proposedRate || event.notes" class="application-event-details">
                                <div v-if="event.proposedRate"><dt>Proposed rate</dt><dd>{{ event.proposedRate }}</dd></div>
                                <div v-if="event.notes"><dt>Additional notes</dt><dd class="application-notes">{{ event.notes }}</dd></div>
                            </dl>
                        </li>
                    </ul>
                </details>
            </section>
        </main>
    </PanelLayout>
</template>

<style scoped src="./offers.css"></style>
