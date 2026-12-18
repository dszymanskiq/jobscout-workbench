<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import { usePollWhile } from '../../composables/usePollWhile';
import { applicationStatuses, employmentLabel, locationLabel, salaryLabels, webLink, type Offer } from '../offers/offer';
import { resultLabel } from './status';

type Coverage = {
    name: string;
    url: string;
    status: string;
    pages: number;
    reviewed: number | null;
    admitted: number;
    duplicates: number;
    unverified: number;
    notes: string[];
    leads?: { title: string; url: string; reason: string }[];
};

const props = defineProps<{
    appName: string;
    timezone: string;
    queueWorkerOnline: boolean;
    run: {
        id: number;
        agent: string;
        model: string | null;
        status: 'queued' | 'running' | 'completed' | 'failed';
        reason: string | null;
        cap: number;
        offerCount: number;
        queuedAt: string;
        startedAt: string | null;
        finishedAt: string | null;
        profile: {
            name: string;
            criteria: string | null;
            locations: string | null;
            exclusions: string[];
            allowOtherWebsites: boolean;
        };
        coverage: Coverage[];
    };
    offers: {
        data: Offer[];
        links: { prev: string | null; next: string | null };
        meta: { current_page: number; last_page: number };
    };
}>();

const isActive = computed(() => ['queued', 'running'].includes(props.run.status));
usePollWhile(isActive, ['run', 'offers', 'queueWorkerOnline']);

const timeFormat = computed(() => new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: props.timezone,
}));

function formatTime(value: string) {
    return timeFormat.value.format(new Date(value));
}

const duration = computed(() => {
    const { startedAt, finishedAt } = props.run;
    if (!startedAt || !finishedAt) return null;

    const seconds = Math.max(0, Math.round((Date.parse(finishedAt) - Date.parse(startedAt)) / 1000));
    const minutes = Math.floor(seconds / 60);
    return minutes ? `${minutes}m ${seconds % 60}s` : `${seconds}s`;
});

const sourceStatuses: Record<string, string> = {
    exhausted: 'Finished checking',
    limit_reached: 'Stopped at offer limit',
    skipped_limit: 'Skipped · offer limit reached',
    partial: 'Partial coverage',
    unavailable: 'Unavailable',
    skipped: 'Skipped',
    pending: 'Waiting',
    searching: 'Searching',
    unreported: 'No progress reported',
};

function coverageLabel(status: string) {
    if (!isActive.value && status === 'pending') return sourceStatuses.unreported;
    if (!isActive.value && status === 'searching') return 'Interrupted';
    return sourceStatuses[status] ?? status;
}

function reviewedLabel(source: Coverage) {
    if (source.admitted > (source.reviewed ?? 0)) return `At least ${source.admitted}`;

    return source.reviewed ?? (isActive.value && source.status === 'searching' ? 'Awaiting update' : '—');
}

</script>

<template>
    <Head :title="`Search details · ${run.profile.name} · ${appName}`" />

    <PanelLayout active="home">
        <main class="panel-content run-page">
            <Link href="/" class="back-link">← Dashboard</Link>

            <header class="run-heading">
                <div>
                    <p class="run-number">Search #{{ run.id }}</p>
                    <h1>{{ run.profile.name }}</h1>
                </div>
                <span class="status-pill" :class="{ 'status-failed': run.status === 'failed' }">
                    {{ isActive && !queueWorkerOnline ? 'Queue worker unavailable' : resultLabel(run) }}
                </span>
            </header>

            <dl class="run-summary" aria-label="Search summary">
                <div>
                    <dt>Offers saved</dt>
                    <dd>{{ run.offerCount }} <span>of {{ run.cap }}</span></dd>
                </div>
                <div>
                    <dt>Coding agent</dt>
                    <dd>{{ run.agent }}</dd>
                </div>
                <div v-if="run.model">
                    <dt>Model override</dt>
                    <dd>{{ run.model }}</dd>
                </div>
                <div>
                    <dt>Started</dt>
                    <dd>
                        <time v-if="run.startedAt" :datetime="run.startedAt">{{ formatTime(run.startedAt) }}</time>
                        <span v-else>Queued {{ formatTime(run.queuedAt) }}</span>
                    </dd>
                </div>
                <div>
                    <dt>Finished</dt>
                    <dd>
                        <time v-if="run.finishedAt" :datetime="run.finishedAt">{{ formatTime(run.finishedAt) }}</time>
                        <span v-else>—</span>
                        <span v-if="duration" class="duration">{{ duration }}</span>
                    </dd>
                </div>
            </dl>

            <section aria-labelledby="sources-heading">
                <h2 id="sources-heading">Job sources</h2>
                <div class="coverage-list">
                    <article v-for="(source, index) in run.coverage" :key="index" class="run-card">
                        <div class="card-heading">
                            <div>
                                <h3>{{ source.name }}</h3>
                                <a v-if="webLink(source.url)" :href="webLink(source.url)" class="source-url" target="_blank" rel="noopener noreferrer">
                                    {{ source.url }}
                                </a>
                            </div>
                            <span
                                class="source-status"
                                :class="{ 'source-searching': isActive && source.status === 'searching' }"
                                role="status"
                            >{{ coverageLabel(source.status) }}</span>
                        </div>
                        <dl class="source-stats">
                            <div><dt>Pages checked</dt><dd>{{ source.pages }}</dd></div>
                            <div><dt>Listings reviewed</dt><dd>{{ reviewedLabel(source) }}</dd></div>
                            <div><dt>Offers saved</dt><dd>{{ source.admitted }}</dd></div>
                            <div><dt>Duplicates</dt><dd>{{ source.duplicates }}</dd></div>
                            <div><dt>Unverified</dt><dd>{{ source.unverified }}</dd></div>
                        </dl>
                        <p v-if="source.status === 'skipped' && run.reason === 'limit_reached'" class="muted">
                            The offer limit was reached before this source was checked.
                        </p>
                        <ul v-if="source.notes?.length" class="source-notes">
                            <li v-for="note in source.notes" :key="note">{{ note }}</li>
                        </ul>
                        <details v-if="source.leads?.length" class="offer-description">
                            <summary>Review notes</summary>
                            <ul>
                                <li v-for="lead in source.leads" :key="lead.url">
                                    <a v-if="webLink(lead.url)" :href="webLink(lead.url)" target="_blank" rel="noopener noreferrer">{{ lead.title }}</a>
                                    <span v-else>{{ lead.title }}</span>
                                    <span class="lead-reason">{{ lead.reason }}</span>
                                </li>
                            </ul>
                        </details>
                    </article>
                    <p v-if="!run.coverage.length" class="muted">No job sources were recorded.</p>
                </div>
            </section>

            <section aria-labelledby="offers-heading">
                <h2 id="offers-heading">Offers saved</h2>
                <div v-if="offers.data.length" class="offers-list">
                    <article v-for="offer in offers.data" :key="offer.id" class="run-card">
                        <div class="card-heading">
                            <div>
                                <h3>
                                    <Link :href="`/offers/${offer.id}`">{{ offer.title }}</Link>
                                </h3>
                                <p class="offer-employer">{{ offer.employer }}</p>
                            </div>
                            <span v-if="locationLabel(offer.location)" class="source-status">{{ locationLabel(offer.location) }}</span>
                        </div>
                        <p v-if="offer.fit" class="fit">{{ offer.fit }}</p>
                        <dl class="offer-facts">
                            <div><dt>Source</dt><dd><a :href="webLink(offer.url)" target="_blank" rel="noopener noreferrer">{{ offer.source ?? 'View listing' }}</a></dd></div>
                            <div v-if="employmentLabel(offer.employmentType)"><dt>Employment</dt><dd>{{ employmentLabel(offer.employmentType) }}</dd></div>
                            <div v-if="salaryLabels(offer.salary).length"><dt>Published pay</dt><dd>{{ salaryLabels(offer.salary).join(' · ') }}</dd></div>
                            <div v-if="offer.deadline"><dt>Deadline</dt><dd><time :datetime="offer.deadline">{{ offer.deadline }}</time></dd></div>
                            <div><dt>Saved</dt><dd><time :datetime="offer.admittedAt">{{ formatTime(offer.admittedAt) }}</time></dd></div>
                            <div v-if="offer.application">
                                <dt>Application</dt>
                                <dd>
                                    <a
                                        v-if="webLink(offer.application.url)"
                                        :href="webLink(offer.application.url)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >{{ applicationStatuses[offer.application.status] ?? 'Application link' }}</a>
                                    <span v-else>{{ applicationStatuses[offer.application.status] ?? 'Unverified' }}</span>
                                </dd>
                            </div>
                        </dl>
                        <details v-if="offer.description" class="offer-description">
                            <summary>Listing description</summary>
                            <p>{{ offer.description }}</p>
                        </details>
                    </article>
                </div>
                <p v-else class="muted">{{ isActive ? 'No offers saved yet.' : 'This run saved no offers.' }}</p>

                <nav v-if="offers.meta.last_page > 1" class="offer-pagination" aria-label="Offers pagination">
                    <Link v-if="offers.links.prev" :href="offers.links.prev" preserve-scroll>Previous</Link>
                    <span>Page {{ offers.meta.current_page }} of {{ offers.meta.last_page }}</span>
                    <Link v-if="offers.links.next" :href="offers.links.next" preserve-scroll>Next</Link>
                </nav>
            </section>

            <details class="run-card profile-card">
                <summary>Search profile used for this run</summary>
                <dl>
                    <div><dt>Website scope</dt><dd>{{ run.profile.allowOtherWebsites ? 'Job sources and linked public websites' : 'Configured job sources only' }}</dd></div>
                    <div v-if="run.profile.criteria"><dt>Search description</dt><dd>{{ run.profile.criteria }}</dd></div>
                    <div v-if="run.profile.locations"><dt>Accepted locations</dt><dd>{{ run.profile.locations }}</dd></div>
                    <div v-if="run.profile.exclusions.length">
                        <dt>Exclusions</dt>
                        <dd><ul><li v-for="rule in run.profile.exclusions" :key="rule">{{ rule }}</li></ul></dd>
                    </div>
                </dl>
            </details>
        </main>
    </PanelLayout>
</template>

<style scoped src="./show.css"></style>
