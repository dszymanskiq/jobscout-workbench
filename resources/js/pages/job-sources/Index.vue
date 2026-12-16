<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobSource } from './types';

defineProps<{
    jobSources: JobSource[];
}>();

const page = usePage();
</script>

<template>
    <Head title="Job sources" />

    <PanelLayout active="job-sources">
        <main class="panel-content">
            <header class="heading">
                <h1>Job sources</h1>
                <Link href="/job-sources/create" class="button button-primary">Add job source</Link>
            </header>
            <p class="hint">Enabled sources are shared by all job types.</p>
            <p v-if="typeof page.flash.status === 'string'" class="status-message" role="status">{{ page.flash.status }}</p>

            <div v-if="jobSources.length" class="panel-card table-card" role="region" aria-label="Global job sources" tabindex="0">
                <table aria-label="Shared job sources">
                    <thead>
                        <tr>
                            <th scope="col">Source</th>
                            <th scope="col">URLs</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="source in jobSources" :key="source.id">
                            <th scope="row">{{ source.name }}</th>
                            <td>
                                <span class="source-url">{{ source.url }}</span>
                                <div v-if="source.search_url" class="search-url">
                                    <span>Search URL</span>
                                    <span class="source-url">{{ source.search_url }}</span>
                                </div>
                            </td>
                            <td><span class="source-status">{{ source.enabled ? 'Enabled' : 'Disabled' }}</span></td>
                            <td><Link :href="`/job-sources/${source.id}/edit`" class="button" :aria-label="`Edit ${source.name}`">Edit</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="panel-card empty-state">No global job sources yet.</p>
            <p class="hint">Direct search and verification require a search engine.</p>
        </main>
    </PanelLayout>
</template>

<style scoped src="./index.css"></style>
