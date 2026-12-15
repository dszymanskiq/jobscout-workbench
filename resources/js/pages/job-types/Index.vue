<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobTypeKind, KindOption } from './types';

type JobType = {
    id: number;
    name: string;
    kind: JobTypeKind;
    sources_count: number;
    allow_other_websites: boolean;
    archived_at: string | null;
};

defineProps<{
    jobTypes: JobType[];
    kinds: KindOption[];
}>();

const page = usePage();
const pending = ref(false);

function saveChange(path: string, data: { direction: 'up' | 'down' } | { archived: boolean }) {
    router.patch(path, data, {
        preserveScroll: true,
        onStart: () => { pending.value = true; },
        onFinish: () => { pending.value = false; },
    });
}
</script>

<template>
    <Head title="Job types" />

    <PanelLayout active="job-types">
        <main class="panel-content">
            <header class="list-heading">
                <h1>Job types</h1>
                <Link href="/job-types/create" class="button button-primary">Add job type</Link>
            </header>

            <p v-if="typeof page.flash.status === 'string'" class="status-message" role="status">{{ page.flash.status }}</p>

            <div v-if="jobTypes.length" class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Job type</th>
                            <th scope="col">Website scope</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(jobType, index) in jobTypes" :key="jobType.id">
                            <th scope="row">
                                <span class="type-name">{{ jobType.name }}</span>
                                <span class="row-detail">{{ kinds.find(kind => kind.value === jobType.kind)?.label }}</span>
                            </th>
                            <td>
                                {{ jobType.allow_other_websites ? 'Other websites allowed' : 'Configured websites' }}
                                <span class="row-detail">{{ jobType.sources_count }} additional {{ jobType.sources_count === 1 ? 'site' : 'sites' }}</span>
                            </td>
                            <td><span class="type-status">{{ jobType.archived_at ? 'Archived' : 'Active' }}</span></td>
                            <td>
                                <div class="row-actions">
                                    <Link :href="`/job-types/${jobType.id}/edit`" class="button">Edit</Link>
                                    <button
                                        type="button" class="button" :aria-label="`Move ${jobType.name} up`"
                                        :disabled="pending || index === 0"
                                        @click="saveChange(`/job-types/${jobType.id}/move`, { direction: 'up' })"
                                    >Up</button>
                                    <button
                                        type="button" class="button" :aria-label="`Move ${jobType.name} down`"
                                        :disabled="pending || index === jobTypes.length - 1"
                                        @click="saveChange(`/job-types/${jobType.id}/move`, { direction: 'down' })"
                                    >Down</button>
                                    <button
                                        type="button" class="button" :disabled="pending"
                                        @click="saveChange(`/job-types/${jobType.id}/archive`, { archived: !jobType.archived_at })"
                                    >{{ jobType.archived_at ? 'Restore' : 'Archive' }}</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="empty-state">
                <p>No job types yet. Add a type to set the roles and websites you want to search.</p>
            </div>
        </main>
    </PanelLayout>
</template>

<style scoped>
.list-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

h1 {
    margin: 0;
    font-size: clamp(2rem, 5vw, 3rem);
    letter-spacing: -0.045em;
}

.status-message {
    padding: 0.75rem 1rem;
    border: 1px solid #c0d5c6;
    border-radius: 0.45rem;
    color: #234b36;
    background: #e6efe7;
}

.table-card,
.empty-state {
    border: 1px solid #d5dfd5;
    border-radius: 0.75rem;
    background: #fff;
}

.table-card {
    overflow: auto;
}

.empty-state {
    padding: 1rem 1.25rem;
    color: #45554a;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
}

th, td {
    padding: 0.9rem 1rem;
    text-align: left;
}

thead {
    color: #45554a;
    background: #f5f7f3;
}

tbody tr {
    border-top: 1px solid #dce5dc;
}

.type-name {
    font-size: 1rem;
    overflow-wrap: anywhere;
}

.row-detail {
    display: block;
    margin-top: 0.3rem;
    color: #45554a;
    font-weight: normal;
}

.type-status {
    padding: 0.15rem 0.45rem;
    border-radius: 0.3rem;
    background: #edf2eb;
}

.row-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    min-width: 13rem;
}

.row-actions .button {
    min-height: 2rem;
    padding: 0.35rem 0.55rem;
    font-size: 0.85rem;
}
</style>
