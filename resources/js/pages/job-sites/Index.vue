<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobSite } from './types';

defineProps<{
    jobSites: JobSite[];
}>();

const page = usePage();
</script>

<template>
    <Head title="Job sites" />

    <PanelLayout active="job-sites">
        <main class="panel-content">
            <header class="heading">
                <h1>Job sites</h1>
                <Link href="/job-sites/create" class="button button-primary">Add job site</Link>
            </header>
            <p class="hint">Enabled sites are shared by all job types.</p>
            <p v-if="typeof page.flash.status === 'string'" class="status-message" role="status">{{ page.flash.status }}</p>

            <div v-if="jobSites.length" class="table-card" role="region" aria-label="Global job sites" tabindex="0">
                <table aria-label="Shared job sites">
                    <thead>
                        <tr>
                            <th scope="col">Site</th>
                            <th scope="col">URLs</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="site in jobSites" :key="site.id">
                            <th scope="row">{{ site.name }}</th>
                            <td>
                                <span class="site-url">{{ site.url }}</span>
                                <div v-if="site.search_url" class="search-url">
                                    <span>Search URL</span>
                                    <span class="site-url">{{ site.search_url }}</span>
                                </div>
                            </td>
                            <td><span class="site-status">{{ site.enabled ? 'Enabled' : 'Disabled' }}</span></td>
                            <td><Link :href="`/job-sites/${site.id}/edit`" class="button" :aria-label="`Edit ${site.name}`">Edit</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="empty-state">No global job sites yet.</p>
            <p class="hint">Direct search and verification require a search engine.</p>
        </main>
    </PanelLayout>
</template>

<style scoped src="./index.css"></style>
