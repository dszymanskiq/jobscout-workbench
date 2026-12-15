<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobSite } from './types';

const props = defineProps<{
    jobSite: JobSite | null;
}>();

const form = useForm({
    name: props.jobSite?.name ?? '',
    url: props.jobSite?.url ?? '',
    search_url: props.jobSite?.search_url ?? '',
    enabled: props.jobSite?.enabled ?? true,
});

function submit() {
    if (props.jobSite) {
        form.put(`/job-sites/${props.jobSite.id}`);
        return;
    }

    form.post('/job-sites');
}
</script>

<template>
    <Head :title="jobSite ? 'Edit job site' : 'Add job site'" />

    <PanelLayout active="job-sites">
        <main class="panel-content edit-page">
            <Link href="/job-sites" class="back-link">← Job sites</Link>
            <h1>{{ jobSite ? 'Edit job site' : 'Add job site' }}</h1>

            <form class="editor" @submit.prevent="submit">
                <p v-if="form.hasErrors" class="field-error" role="alert">Check the highlighted fields.</p>
                <div class="field">
                    <label for="site-name">Name</label>
                    <input
                        id="site-name" v-model="form.name" type="text" maxlength="255" required
                        placeholder="Company careers" :aria-invalid="Boolean(form.errors.name)"
                        :aria-describedby="form.errors.name ? 'site-name-error' : undefined"
                    >
                    <span v-if="form.errors.name" id="site-name-error" class="field-error">{{ form.errors.name }}</span>
                </div>
                <div class="field">
                    <label for="site-url">Starting URL</label>
                    <span id="site-url-hint" class="hint">Enter the full address of the job listings or careers page.</span>
                    <input
                        id="site-url" v-model="form.url" type="url" maxlength="2048" required
                        placeholder="https://example.com/careers" :aria-invalid="Boolean(form.errors.url)"
                        :aria-describedby="form.errors.url ? 'site-url-hint site-url-error' : 'site-url-hint'"
                    >
                    <span v-if="form.errors.url" id="site-url-error" class="field-error">{{ form.errors.url }}</span>
                </div>
                <div class="field">
                    <label for="site-search-url">Search URL <span class="hint">(optional)</span></label>
                    <span id="site-search-url-hint" class="hint">Use the address that opens the site's search page or a saved filter.</span>
                    <input
                        id="site-search-url" v-model="form.search_url" type="url" maxlength="2048"
                        placeholder="https://example.com/jobs?location=remote" :aria-invalid="Boolean(form.errors.search_url)"
                        :aria-describedby="form.errors.search_url ? 'site-search-url-hint site-search-url-error' : 'site-search-url-hint'"
                    >
                    <span v-if="form.errors.search_url" id="site-search-url-error" class="field-error">{{ form.errors.search_url }}</span>
                </div>
                <div class="field">
                    <label class="checkbox">
                        <input
                            v-model="form.enabled" type="checkbox" :aria-invalid="Boolean(form.errors.enabled)"
                            :aria-describedby="form.errors.enabled ? 'site-enabled-hint site-enabled-error' : 'site-enabled-hint'"
                        >
                        Enabled
                    </label>
                    <span id="site-enabled-hint" class="hint">Every job type inherits this site while it is enabled.</span>
                    <span v-if="form.errors.enabled" id="site-enabled-error" class="field-error">{{ form.errors.enabled }}</span>
                </div>
                <footer class="actions">
                    <button class="button button-primary" type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving…' : (jobSite ? 'Save changes' : 'Add job site') }}
                    </button>
                    <Link href="/job-sites" class="button">Cancel</Link>
                </footer>
            </form>
        </main>
    </PanelLayout>
</template>

<style scoped src="./form.css"></style>
