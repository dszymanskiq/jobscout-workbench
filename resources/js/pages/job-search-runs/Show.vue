<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import { resultLabel } from './status';

type Place = { address?: { addressLocality?: string; addressCountry?: string } };
type Region = { name?: string };
type Salary = {
    currency?: string;
    value?: { value?: number; minValue?: number; maxValue?: number; unitText?: string };
};
type Offer = {
    id: number;
    title: string;
    employer: string;
    source: string | null;
    url: string;
    fit: string | null;
    description: string | null;
    deadline: string | null;
    admittedAt: string;
    location: { places?: Place | Place[]; requirements?: Region | Region[]; mode?: string | string[] };
    employmentType: string | string[] | null;
    salary: Salary | Salary[] | null;
    application: { status: string; url: string | null } | null;
};
type Coverage = {
    name: string;
    url: string;
    status: string;
    pages: number;
    reviewed: number;
    admitted: number;
    duplicates: number;
    unverified: number;
    notes: string[];
    leads?: { title: string; url: string; reason: string }[];
};

const props = defineProps<{
    appName: string;
    reportingTimezone: string;
    run: {
        id: number;
        agent: string;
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
const { start, stop } = usePoll(2000, { only: ['run', 'offers'] }, { autoStart: false });
watch(isActive, (active) => active ? start() : stop(), { immediate: true });

const timeFormat = computed(() => new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: props.reportingTimezone,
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
    exhausted: 'Checked',
    limit_reached: 'Limit reached',
    partial: 'Partial coverage',
    unavailable: 'Unavailable',
    skipped: 'Skipped',
    pending: 'Pending',
    searching: 'Searching…',
};

const applicationStatuses: Record<string, string> = {
    interactive_button: 'Apply button on listing',
    email_gate: 'Email application',
    public_page: 'Public page checked',
    inactive: 'Application link inactive',
    unverified_link: 'Application link unverified',
    unverified: 'Application route unverified',
};

function coverageLabel(status: string) {
    if (!isActive.value && status === 'pending') return 'Skipped';
    if (!isActive.value && status === 'searching') return 'Interrupted';
    return sourceStatuses[status] ?? status;
}

function list<T>(values: T | T[] | null | undefined): T[] {
    return Array.isArray(values) ? values : values == null ? [] : [values];
}

function locationLabel(location: Offer['location']) {
    const cities = list(location.places).map((place) => place?.address?.addressLocality).filter(Boolean);
    const regions = list(location.requirements).map((region) => region?.name).filter(Boolean);
    const remote = list(location.mode).includes('TELECOMMUTE');

    if (remote) return regions.length ? `Remote · ${[...new Set(regions)].join(', ')}` : 'Remote';
    return [...new Set(cities.length ? cities : regions)].join(', ');
}

function employmentLabel(employment: Offer['employmentType']) {
    return list(employment)
        .filter((value) => typeof value === 'string')
        .map((value) => value.replaceAll('_', ' ').toLowerCase())
        .join(', ');
}

function salaryLabels(salary: Offer['salary']) {
    return list(salary).flatMap((entry) => {
        if (!entry?.value) return [];

        const { currency, value } = entry;
        const minimum = value.minValue?.toLocaleString();
        const maximum = value.maxValue?.toLocaleString();
        const amount = minimum && maximum ? `${minimum}–${maximum}` : value.value?.toLocaleString() ?? minimum ?? maximum;
        if (!amount) return [];

        const pay = typeof currency === 'string' ? `${amount} ${currency}` : amount;
        return [typeof value.unitText === 'string' ? `${pay} / ${value.unitText.toLowerCase()}` : pay];
    });
}

function webLink(value: string | null) {
    return value && /^https?:\/\//i.test(value) ? value : undefined;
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
                    {{ resultLabel(run) }}
                </span>
            </header>

            <dl class="run-summary" aria-label="Search summary">
                <div>
                    <dt>Offers found</dt>
                    <dd>{{ run.offerCount }} <span>of {{ run.cap }}</span></dd>
                </div>
                <div>
                    <dt>Coding agent</dt>
                    <dd>{{ run.agent }}</dd>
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
                            <span class="source-status">{{ coverageLabel(source.status) }}</span>
                        </div>
                        <dl class="source-stats">
                            <div><dt>Pages checked</dt><dd>{{ source.pages }}</dd></div>
                            <div><dt>Listings reviewed</dt><dd>{{ source.reviewed }}</dd></div>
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
                <h2 id="offers-heading">Offers found</h2>
                <div v-if="offers.data.length" class="offers-list">
                    <article v-for="offer in offers.data" :key="offer.id" class="run-card">
                        <div class="card-heading">
                            <div>
                                <h3>
                                    <a :href="webLink(offer.url)" target="_blank" rel="noopener noreferrer">{{ offer.title }}</a>
                                </h3>
                                <p class="offer-employer">{{ offer.employer }}</p>
                            </div>
                            <span v-if="locationLabel(offer.location)" class="source-status">{{ locationLabel(offer.location) }}</span>
                        </div>
                        <p v-if="offer.fit" class="fit">{{ offer.fit }}</p>
                        <dl class="offer-facts">
                            <div v-if="offer.source"><dt>Source</dt><dd>{{ offer.source }}</dd></div>
                            <div v-if="employmentLabel(offer.employmentType)"><dt>Employment</dt><dd>{{ employmentLabel(offer.employmentType) }}</dd></div>
                            <div v-if="salaryLabels(offer.salary).length"><dt>Published pay</dt><dd>{{ salaryLabels(offer.salary).join(' · ') }}</dd></div>
                            <div v-if="offer.deadline"><dt>Deadline</dt><dd><time :datetime="offer.deadline">{{ offer.deadline.slice(0, 10) }}</time></dd></div>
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
