<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PanelLayout from '../components/PanelLayout.vue';

defineProps<{
    appName: string;
    jobTypes: { id: number; name: string }[];
}>();
</script>

<template>
    <Head :title="`Dashboard · ${appName}`" />

    <PanelLayout active="home">
        <main class="panel-content">
            <h1>Dashboard</h1>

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
                            <th scope="row" class="job-type">{{ jobType.name }}</th>
                            <td class="count">0</td>
                            <td class="count">0</td>
                            <td class="count" aria-label="No finished search">—</td>
                            <td>
                                <button
                                    type="button" class="button button-primary run-button" disabled
                                    :aria-label="`Run search for ${jobType.name}`"
                                    aria-describedby="search-availability"
                                >Run search</button>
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

            <p v-if="jobTypes.length" id="search-availability" class="availability">
                Run search will be available when search execution is connected.
            </p>
        </main>
    </PanelLayout>
</template>

<style scoped src="./dashboard.css"></style>
