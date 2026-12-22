<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobSource } from './types';

const props = defineProps<{
    jobSource: JobSource | null;
}>();

const form = useForm({
    name: props.jobSource?.name ?? '',
    url: props.jobSource?.url ?? '',
    search_url: props.jobSource?.search_url ?? '',
    search_instructions: props.jobSource?.search_instructions ?? '',
    enabled: props.jobSource?.enabled ?? true,
});

function submit() {
    if (props.jobSource) {
        form.put(`/job-sources/${props.jobSource.id}`);
        return;
    }

    form.post('/job-sources');
}
</script>

<template>
    <Head :title="jobSource ? 'Edit job source' : 'Add job source'" />

    <PanelLayout active="job-sources">
        <main class="panel-content edit-page">
            <Link href="/job-sources" class="back-link">← Job sources</Link>
            <h1>{{ jobSource ? 'Edit job source' : 'Add job source' }}</h1>

            <form class="editor" @submit.prevent="submit">
                <p v-if="form.hasErrors" class="field-error" role="alert">Check the highlighted fields.</p>
                <div class="field">
                    <label for="source-name">Name</label>
                    <input
                        id="source-name" v-model="form.name" type="text" maxlength="255" required
                        placeholder="Company careers" :aria-invalid="Boolean(form.errors.name)"
                        :aria-describedby="form.errors.name ? 'source-name-error' : undefined"
                    >
                    <span v-if="form.errors.name" id="source-name-error" class="field-error">{{ form.errors.name }}</span>
                </div>
                <div class="field">
                    <label for="source-url">Starting URL</label>
                    <span id="source-url-hint" class="hint">Enter the full address of the job listings or careers page.</span>
                    <input
                        id="source-url" v-model="form.url" type="url" maxlength="2048" required
                        placeholder="https://example.com/careers" :aria-invalid="Boolean(form.errors.url)"
                        :aria-describedby="form.errors.url ? 'source-url-hint source-url-error' : 'source-url-hint'"
                    >
                    <span v-if="form.errors.url" id="source-url-error" class="field-error">{{ form.errors.url }}</span>
                </div>
                <div class="field">
                    <label for="source-search-url">Search URL <span class="hint">(optional)</span></label>
                    <span id="source-search-url-hint" class="hint">Use the address that opens the site's search page or a saved filter.</span>
                    <input
                        id="source-search-url" v-model="form.search_url" type="url" maxlength="2048"
                        placeholder="https://example.com/jobs?location=remote" :aria-invalid="Boolean(form.errors.search_url)"
                        :aria-describedby="form.errors.search_url ? 'source-search-url-hint source-search-url-error' : 'source-search-url-hint'"
                    >
                    <span v-if="form.errors.search_url" id="source-search-url-error" class="field-error">{{ form.errors.search_url }}</span>
                </div>
                <div class="field">
                    <label for="source-instructions">Search instructions <span class="hint">(optional)</span></label>
                    <span id="source-instructions-hint" class="hint">Tell the search agent how to find listings on this site, including filters or pagination.</span>
                    <textarea
                        id="source-instructions" v-model="form.search_instructions" rows="3" maxlength="2000"
                        placeholder="Use the pn query parameter to move through results and keep the active filters."
                        :aria-invalid="Boolean(form.errors.search_instructions)"
                        :aria-describedby="form.errors.search_instructions ? 'source-instructions-hint source-instructions-error' : 'source-instructions-hint'"
                    />
                    <span v-if="form.errors.search_instructions" id="source-instructions-error" class="field-error">{{ form.errors.search_instructions }}</span>
                </div>
                <div class="field">
                    <label class="checkbox">
                        <input
                            v-model="form.enabled" type="checkbox" :aria-invalid="Boolean(form.errors.enabled)"
                            :aria-describedby="form.errors.enabled ? 'source-enabled-hint source-enabled-error' : 'source-enabled-hint'"
                        >
                        Enabled
                    </label>
                    <span id="source-enabled-hint" class="hint">Every job type inherits this source while it is enabled.</span>
                    <span v-if="form.errors.enabled" id="source-enabled-error" class="field-error">{{ form.errors.enabled }}</span>
                </div>
                <footer class="actions">
                    <button class="button button-primary" type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving…' : (jobSource ? 'Save changes' : 'Add job source') }}
                    </button>
                    <Link href="/job-sources" class="button">Cancel</Link>
                </footer>
            </form>
        </main>
    </PanelLayout>
</template>

<style scoped src="./form.css"></style>
