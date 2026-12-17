<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import { usePollWhile } from '../../composables/usePollWhile';
import ApplicationAction from './ApplicationAction.vue';
import CoverLetterRow from './CoverLetterRow.vue';
import OfferReviewAction from './OfferReviewAction.vue';
import { employmentLabel, isGeneratingCoverLetter, locationLabel, reviewStatusLabels, salaryLabels, webLink, type Offer, type ReviewStatus } from './offer';

type Filters = {
    q: string;
    job_type: string;
    application: string;
    review_status: ReviewStatus | '';
    sort: 'asc' | 'desc';
};

const props = defineProps<{
    timezone: string;
    offers: {
        data: Offer[];
        links: { prev: string | null; next: string | null };
        meta: { current_page: number; last_page: number; from: number | null; to: number | null; total: number };
    };
    filters: Filters;
    jobTypes: { id: number; name: string }[];
    hasCoverLetterTemplate: boolean;
    queueWorkerOnline: boolean;
}>();

const form = useForm({ ...props.filters });
const page = usePage();
const hasFilters = computed(() => Boolean(props.filters.q || props.filters.job_type || props.filters.application || props.filters.review_status));
const hasPendingLetters = computed(() => props.offers.data.some((offer) => isGeneratingCoverLetter(offer.coverLetterStatus)));
usePollWhile(hasPendingLetters, ['offers', 'queueWorkerOnline']);

watch(() => props.filters, (filters) => form.defaults(filters).reset());

function offersQuery({ sort, ...filters }: Filters) {
    const query = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));

    return sort === 'asc' ? { ...query, sort } : query;
}

function filterOffers() {
    form.transform(offersQuery).get('/offers');
}

const dateFormat = computed(() => new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeZone: props.timezone,
}));
</script>

<template>
    <Head title="Offers" />

    <PanelLayout active="offers">
        <main class="panel-content offers-page">
            <h1>Offers</h1>

            <form class="offer-filters" @submit.prevent="filterOffers">
                <div>
                    <label for="offer-query">Role or employer</label>
                    <input id="offer-query" v-model="form.q" type="search" maxlength="255" placeholder="Search offers">
                </div>
                <div>
                    <label for="offer-job-type">Job type</label>
                    <select id="offer-job-type" v-model="form.job_type">
                        <option value="">All job types</option>
                        <option v-for="type in jobTypes" :key="type.id" :value="String(type.id)">{{ type.name }}</option>
                    </select>
                </div>
                <div>
                    <label for="offer-application">Application</label>
                    <select id="offer-application" v-model="form.application">
                        <option value="">Any status</option>
                        <option value="unsent">Not sent</option>
                        <option value="sent">Sent</option>
                    </select>
                </div>
                <div>
                    <label for="offer-review">Review status</label>
                    <select id="offer-review" v-model="form.review_status">
                        <option value="">All review statuses</option>
                        <option v-for="(label, value) in reviewStatusLabels" :key="value" :value="value">{{ label }}</option>
                    </select>
                </div>
                <button class="button button-primary" type="submit" :disabled="form.processing">Filter</button>
                <Link v-if="hasFilters" href="/offers">Clear filters</Link>
            </form>

            <p v-if="typeof page.flash.cover_letter_error === 'string'" class="offer-error" role="alert">{{ page.flash.cover_letter_error }}</p>

            <template v-if="offers.data.length">
                <p class="muted results-count" role="status">Showing {{ offers.meta.from }}–{{ offers.meta.to }} of {{ offers.meta.total }}</p>
                <div class="panel-card table-card" role="region" aria-label="Offers table" tabindex="0">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col" :aria-sort="filters.sort === 'asc' ? 'ascending' : 'descending'">
                                    <Link
                                        href="/offers" :data="offersQuery({ ...filters, sort: filters.sort === 'asc' ? 'desc' : 'asc' })"
                                        :aria-label="filters.sort === 'asc' ? 'Sort by ID, newest first' : 'Sort by ID, oldest first'"
                                        class="offer-sort" preserve-scroll
                                    >ID <span aria-hidden="true">{{ filters.sort === 'asc' ? '↑' : '↓' }}</span></Link>
                                </th>
                                <th scope="col">Role and employer</th>
                                <th scope="col">Job type</th>
                                <th scope="col">Location</th>
                                <th scope="col">Contract and pay</th>
                                <th scope="col">Found / deadline</th>
                                <th scope="col">Links</th>
                                <th scope="col">Application</th>
                                <th scope="col">Cover letter</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="offer in offers.data" :key="offer.id">
                                <td>{{ offer.id }}</td>
                                <th scope="row">
                                    <Link :href="`/offers/${offer.id}`">{{ offer.title }}</Link>
                                    <span class="secondary">{{ offer.employer }}</span>
                                </th>
                                <td>{{ offer.jobType?.name }}</td>
                                <td>{{ locationLabel(offer.location) || '—' }}</td>
                                <td>
                                    {{ employmentLabel(offer.employmentType) || '—' }}
                                    <span v-for="(pay, index) in salaryLabels(offer.salary)" :key="index" class="secondary">{{ pay }}</span>
                                </td>
                                <td>
                                    <time :datetime="offer.admittedAt">{{ dateFormat.format(new Date(offer.admittedAt)) }}</time>
                                    <span v-if="offer.deadline" class="secondary">Due {{ offer.deadline }}</span>
                                </td>
                                <td>
                                    <a :href="webLink(offer.url)" target="_blank" rel="noopener noreferrer">{{ offer.source ?? 'Listing' }}</a>
                                    <a
                                        v-if="webLink(offer.application?.url)" class="secondary" :href="webLink(offer.application?.url)"
                                        target="_blank" rel="noopener noreferrer"
                                    >Apply</a>
                                </td>
                                <td class="offer-action-cell">
                                    <ApplicationAction :offer-id="offer.id" :sent="Boolean(offer.sentAt)" />
                                    <div class="application-statuses">
                                        <span class="application-status" :class="{ 'is-sent': offer.sentAt }" aria-live="polite">
                                            {{ offer.sentAt ? 'Sent' : 'Not sent' }}
                                        </span>
                                        <OfferReviewAction :offer-id="offer.id" :review-status="offer.reviewStatus" />
                                    </div>
                                </td>
                                <td class="offer-action-cell">
                                    <CoverLetterRow
                                        :offer="offer" :has-template="hasCoverLetterTemplate" :worker-online="queueWorkerOnline"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <nav v-if="offers.meta.last_page > 1" class="offer-pagination" aria-label="Offers pagination">
                    <Link v-if="offers.links.prev" :href="offers.links.prev">Previous</Link>
                    <span>Page {{ offers.meta.current_page }} of {{ offers.meta.last_page }}</span>
                    <Link v-if="offers.links.next" :href="offers.links.next">Next</Link>
                </nav>
            </template>

            <div v-else class="panel-card empty-state" role="status">
                <p v-if="hasFilters">No offers match these filters.</p>
                <template v-else>
                    <p>No offers saved yet.</p>
                    <Link href="/">Run a job search from the dashboard</Link>
                </template>
            </div>
        </main>
    </PanelLayout>
</template>

<style scoped src="./offers.css"></style>
