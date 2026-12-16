<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import ApplicationAction from './ApplicationAction.vue';
import CoverLetterPanel from './CoverLetterPanel.vue';
import { applicationStatuses, employmentLabel, locationLabel, salaryLabels, webLink, type CoverLetter, type Offer } from './offer';

const props = defineProps<{
    timezone: string;
    offer: Offer;
    coverLetter: CoverLetter;
    hasCoverLetterTemplate: boolean;
    queueWorkerOnline: boolean;
    applicationHistory: { id: number; sent: boolean; recordedAt: string }[];
}>();

const dateFormat = computed(() => new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: props.timezone,
}));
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

            <dl class="offer-card offer-facts">
                <div><dt>Location and work mode</dt><dd>{{ locationLabel(offer.location) || '—' }}</dd></div>
                <div><dt>Contract</dt><dd>{{ employmentLabel(offer.employmentType) || '—' }}</dd></div>
                <div><dt>Published pay</dt><dd>{{ salaryLabels(offer.salary).join(' · ') || '—' }}</dd></div>
                <div><dt>Published</dt><dd>{{ offer.published || '—' }}</dd></div>
                <div><dt>Deadline</dt><dd>{{ offer.deadline || '—' }}</dd></div>
                <div><dt>Found</dt><dd><time :datetime="offer.admittedAt">{{ dateFormat.format(new Date(offer.admittedAt)) }}</time></dd></div>
                <div><dt>Job source</dt><dd>{{ offer.source ?? '—' }}</dd></div>
                <div v-if="coverLetter.postingLanguage"><dt>Posting language</dt><dd>{{ coverLetter.postingLanguage }}</dd></div>
                <div v-if="coverLetter.employerLanguage"><dt>Employer’s application language</dt><dd>{{ coverLetter.employerLanguage }}</dd></div>
                <div><dt>Application route</dt><dd>{{ applicationStatuses[offer.application?.status ?? ''] ?? 'Unverified' }}</dd></div>
                <div><dt>Search run</dt><dd><Link :href="`/search-runs/${offer.searchRunId}`">View search details</Link></dd></div>
            </dl>

            <section v-if="offer.fit || offer.followUp || offer.description" class="offer-card offer-evidence" aria-label="Listing evidence">
                <div v-if="offer.fit"><h2>Why it fits</h2><p>{{ offer.fit }}</p></div>
                <div v-if="offer.followUp"><h2>What to confirm</h2><p>{{ offer.followUp }}</p></div>
                <div v-if="offer.description"><h2>Listing summary</h2><p>{{ offer.description }}</p></div>
            </section>

            <section class="offer-card" aria-labelledby="cover-letter-heading">
                <CoverLetterPanel
                    :offer-id="offer.id" :letter="coverLetter" :has-template="hasCoverLetterTemplate" :worker-online="queueWorkerOnline"
                />
            </section>

            <section class="offer-card" aria-labelledby="application-heading">
                <div class="application-heading">
                    <div>
                        <h2 id="application-heading">Application</h2>
                        <p aria-live="polite">
                            <template v-if="offer.sentAt">Sent · <time :datetime="offer.sentAt">{{ dateFormat.format(new Date(offer.sentAt)) }}</time></template>
                            <template v-else>Not sent</template>
                        </p>
                    </div>
                    <ApplicationAction :offer-id="offer.id" :sent="Boolean(offer.sentAt)" />
                </div>
                <details v-if="applicationHistory.length" class="application-history">
                    <summary>Application history</summary>
                    <ul>
                        <li v-for="event in applicationHistory" :key="event.id">
                            {{ event.sent ? 'Marked as sent' : 'Sent status removed' }} ·
                            <time :datetime="event.recordedAt">{{ dateFormat.format(new Date(event.recordedAt)) }}</time>
                        </li>
                    </ul>
                </details>
            </section>
        </main>
    </PanelLayout>
</template>

<style scoped src="./offers.css"></style>
