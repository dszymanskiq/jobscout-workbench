<script setup lang="ts">
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import PanelLayout from '../components/PanelLayout.vue';
import { resultLabel } from './job-search-runs/status';

type FinishedRun = {
    count: number;
    url: string | null;
    agent: string;
    status: 'completed' | 'failed';
    reason: string;
    finishedAt: string;
};

const props = defineProps<{
    appName: string;
    timezone: string;
    queueWorkerOnline: boolean;
    jobTypes: {
        id: number;
        name: string;
        deleted_at: string | null;
        allTime: number;
        today: number;
        activeRun: 'queued' | 'running' | null;
        activeRunUrl: string | null;
        lastSearch: FinishedRun | null;
    }[];
}>();

const page = usePage();
const submitting = reactive(new Set<number>());
const searchError = computed(() => page.props.errors.search);
const hasActiveRun = computed(() => props.jobTypes.some((type) => type.activeRun));
const { start, stop } = usePoll(2000, { only: ['jobTypes', 'queueWorkerOnline'] }, { autoStart: false });

watch(hasActiveRun, (active) => active ? start() : stop(), { immediate: true });

const timeFormat = computed(() => new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: props.timezone,
}));

function runSearch(id: number) {
    if (submitting.has(id)) return;

    submitting.add(id);
    router.post(`/job-types/${id}/search-runs`, {}, {
        preserveScroll: true,
        onFinish: () => { submitting.delete(id); },
    });
}

</script>

<template>
    <Head :title="`Dashboard · ${appName}`" />

    <PanelLayout active="home">
        <main class="panel-content">
            <h1>Dashboard</h1>

            <p v-if="searchError" class="search-error" role="alert">
                {{ searchError }}
            </p>
            <p v-else-if="hasActiveRun && !queueWorkerOnline" class="search-error" role="status">Queue worker unavailable.</p>

            <div class="table-card" role="region" aria-label="Job search results" tabindex="0">
                <table aria-label="Offers found by job type">
                    <thead>
                        <tr>
                            <th scope="col" class="job-type">Job type</th>
                            <th scope="col" class="count">All time</th>
                            <th scope="col" class="count">Today</th>
                            <th scope="col" class="count">Last search</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="jobType in jobTypes" :key="jobType.id">
                            <th scope="row" class="job-type">
                                {{ jobType.name }}
                                <small v-if="jobType.deleted_at" class="run-time">Deleted</small>
                            </th>
                            <td class="count">{{ jobType.allTime }}</td>
                            <td class="count">{{ jobType.today }}</td>
                            <td class="count" aria-live="polite">
                                <template v-if="jobType.lastSearch">
                                    <span class="run-count">{{ jobType.lastSearch.count }}</span>
                                    <span class="run-status" :class="{ 'run-failed': jobType.lastSearch.status === 'failed' }">
                                        {{ resultLabel(jobType.lastSearch) }}
                                    </span>
                                    <Link
                                        v-if="jobType.lastSearch.url"
                                        :href="jobType.lastSearch.url"
                                        class="details-link"
                                        :aria-label="'View last search details for ' + jobType.name"
                                    >View details</Link>
                                    <time class="run-time" :datetime="jobType.lastSearch.finishedAt">
                                        {{ timeFormat.format(new Date(jobType.lastSearch.finishedAt)) }}
                                    </time>
                                </template>
                                <span v-else aria-label="No finished search">—</span>
                                <Link
                                    v-if="jobType.activeRunUrl"
                                    :href="jobType.activeRunUrl"
                                    class="details-link"
                                    :aria-label="'View current search for ' + jobType.name"
                                >View current run</Link>
                            </td>
                            <td>
                                <button
                                    type="button" class="button button-primary run-button"
                                    :class="{ 'run-active': jobType.activeRun || submitting.has(jobType.id) }"
                                    :disabled="jobType.deleted_at !== null || !!jobType.activeRun || submitting.has(jobType.id)"
                                    :aria-label="`Run search for ${jobType.name}`"
                                    @click="runSearch(jobType.id)"
                                >
                                    {{ jobType.activeRun === 'running' ? 'Searching…' : jobType.activeRun || submitting.has(jobType.id) ? 'Queued…' : 'Run search' }}
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!jobTypes.length">
                            <td class="empty-state" colspan="5">
                                No job types yet. <Link href="/job-types/create">Add a job type</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </main>
    </PanelLayout>
</template>

<style scoped src="./dashboard.css"></style>
