<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';

type JobType = {
    id: number;
    name: string;
    sources_count: number;
    allow_other_websites: boolean;
    deleted_at: string | null;
};

const props = defineProps<{
    jobTypes: JobType[];
}>();

const page = usePage();
const pending = ref(false);
const activeCount = computed(() => props.jobTypes.filter(jobType => jobType.deleted_at === null).length);

function saveChange(method: 'patch' | 'delete', path: string, data?: { direction: 'up' | 'down' }) {
    router.visit(path, {
        method,
        data,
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

            <div v-if="jobTypes.length" class="panel-card table-card">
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
                            </th>
                            <td>
                                {{ jobType.allow_other_websites ? 'Other websites allowed' : 'Configured websites' }}
                                <span class="row-detail">{{ jobType.sources_count }} additional {{ jobType.sources_count === 1 ? 'source' : 'sources' }}</span>
                            </td>
                            <td><span class="type-status">{{ jobType.deleted_at ? 'Deleted' : 'Active' }}</span></td>
                            <td>
                                <div class="row-actions">
                                    <button
                                        v-if="jobType.deleted_at"
                                        type="button" class="button" :disabled="pending"
                                        @click="saveChange('patch', `/job-types/${jobType.id}/restore`)"
                                    >Restore</button>
                                    <template v-else>
                                        <Link :href="`/job-types/${jobType.id}/edit`" class="button">Edit</Link>
                                        <button
                                            type="button" class="button" :aria-label="`Move ${jobType.name} up`"
                                            :disabled="pending || index === 0"
                                            @click="saveChange('patch', `/job-types/${jobType.id}/move`, { direction: 'up' })"
                                        >Up</button>
                                        <button
                                            type="button" class="button" :aria-label="`Move ${jobType.name} down`"
                                            :disabled="pending || index === activeCount - 1"
                                            @click="saveChange('patch', `/job-types/${jobType.id}/move`, { direction: 'down' })"
                                        >Down</button>
                                        <button
                                            type="button" class="button" :disabled="pending"
                                            @click="saveChange('delete', `/job-types/${jobType.id}`)"
                                        >Delete</button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="panel-card empty-state">
                <p>No job types yet. Add a type to set the roles and websites you want to search.</p>
            </div>
        </main>
    </PanelLayout>
</template>

<style scoped src="./index.css"></style>
