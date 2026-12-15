<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobTypeForm } from './types';

const props = defineProps<{
    jobType: ({ id: number } & JobTypeForm) | null;
    globalSources: { id: number; name: string; url: string }[];
}>();

const form = useForm<JobTypeForm>({
    name: props.jobType?.name ?? '',
    criteria: props.jobType?.criteria ?? '',
    inclusion_examples: props.jobType?.inclusion_examples ?? '',
    exclusion_examples: props.jobType?.exclusion_examples ?? '',
    location_rules: props.jobType?.location_rules ?? '',
    verification_notes: props.jobType?.verification_notes ?? '',
    allow_other_websites: props.jobType?.allow_other_websites ?? false,
    sources: props.jobType?.sources.map(({ id, name, url, enabled }) => ({ id, name, url, enabled })) ?? [],
});

const fields = [
    {
        key: 'criteria', label: 'Search criteria', rows: 4, wide: true,
        hint: 'Describe the work, required skills, and skills you would prefer.',
        example: 'Build and maintain Laravel APIs.\nPrefer experience with MySQL.',
    },
    {
        key: 'inclusion_examples', label: 'Examples to include', rows: 3, wide: false,
        hint: 'List job titles or responsibilities that are a good match.',
        example: 'Backend PHP Developer\nBuild API integrations',
    },
    {
        key: 'exclusion_examples', label: 'Examples to exclude', rows: 3, wide: false,
        hint: 'List job titles or responsibilities you want the search to skip.',
        example: 'Frontend-only developer\nManagement roles without coding',
    },
    {
        key: 'location_rules', label: 'Location and work mode', rows: 3, wide: false,
        hint: 'Specify eligible locations and any limit on time in the office.',
        example: 'Remote from Poland.\nHybrid in Warsaw up to one day a week.',
    },
    {
        key: 'verification_notes', label: 'What to verify', rows: 3, wide: false,
        hint: 'List facts to check in the posting or on the employer’s website.',
        example: 'Confirm eligibility to work remotely from Poland.\nCheck the application deadline.',
    },
] as const;

function submit() {
    if (props.jobType) {
        form.put(`/job-types/${props.jobType.id}`);
        return;
    }

    form.post('/job-types');
}
</script>

<template>
    <Head :title="jobType ? 'Edit job type' : 'Add job type'" />

    <PanelLayout active="job-types">
        <main class="panel-content edit-page">
            <Link href="/job-types" class="back-link">← Job types</Link>
            <h1>{{ jobType ? 'Edit job type' : 'Add job type' }}</h1>

            <form class="type-editor" @submit.prevent="submit">
                <p v-if="form.hasErrors" class="error-summary" role="alert">Check the highlighted fields.</p>

                <fieldset class="editor-card">
                    <legend>Search profile</legend>
                    <p class="field-hint profile-hint">Only the name is required. Write in plain text, with one requirement or example per line.</p>
                    <div class="field-grid">
                        <div class="field field-wide">
                            <label for="job-type-name">Name</label>
                            <span id="job-type-name-hint" class="field-hint">Give this search a short label for the job types list.</span>
                            <input
                                id="job-type-name" v-model="form.name" type="text" maxlength="255" required
                                placeholder="Backend PHP developer" :aria-invalid="Boolean(form.errors.name)"
                                :aria-describedby="form.errors.name ? 'job-type-name-hint job-type-name-error' : 'job-type-name-hint'"
                            >
                            <span v-if="form.errors.name" id="job-type-name-error" class="field-error">{{ form.errors.name }}</span>
                        </div>
                        <div v-for="field in fields" :key="field.key" class="field" :class="{ 'field-wide': field.wide }">
                            <label :for="field.key">{{ field.label }}</label>
                            <span :id="`${field.key}-hint`" class="field-hint">{{ field.hint }}</span>
                            <textarea
                                :id="field.key" v-model="form[field.key]" :rows="field.rows" maxlength="10000"
                                :placeholder="field.example" :aria-invalid="Boolean(form.errors[field.key])"
                                :aria-describedby="form.errors[field.key] ? `${field.key}-hint ${field.key}-error` : `${field.key}-hint`"
                            />
                            <span v-if="form.errors[field.key]" :id="`${field.key}-error`" class="field-error">{{ form.errors[field.key] }}</span>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="editor-card">
                    <legend>Search websites</legend>
                    <label class="checkbox-label">
                        <input v-model="form.allow_other_websites" type="checkbox" aria-describedby="broader-search-hint">
                        Allow search on other websites
                    </label>
                    <p id="broader-search-hint" class="field-hint">Search beyond the global and additional sites listed here.</p>
                    <p v-if="form.errors.allow_other_websites" class="field-error">{{ form.errors.allow_other_websites }}</p>

                    <h2>Inherited global sites</h2>
                    <ul v-if="globalSources.length" class="inherited-list">
                        <li v-for="source in globalSources" :key="source.id">
                            <strong>{{ source.name }}</strong> <span>{{ source.url }}</span>
                        </li>
                    </ul>
                    <p v-else class="field-hint">No enabled global sites are configured.</p>

                    <h2>Additional sites</h2>
                    <p class="field-hint additional-sites-hint">Add a site name and the full URL of its job listings or careers page.</p>
                    <p v-if="form.errors.sources" class="field-error">{{ form.errors.sources }}</p>

                    <fieldset v-for="(source, index) in form.sources" :key="source.id === null ? `new-${index}` : `saved-${source.id}`" class="source-row">
                        <legend class="source-legend">Site {{ index + 1 }}</legend>
                        <div class="field-grid">
                            <label class="field">
                                <span>Source name</span>
                                <input v-model="source.name" type="text" maxlength="255" placeholder="Company careers" required :aria-invalid="Boolean(form.errors[`sources.${index}.name`])">
                                <span v-if="form.errors[`sources.${index}.name`]" class="field-error">{{ form.errors[`sources.${index}.name`] }}</span>
                            </label>
                            <label class="field">
                                <span>Source URL</span>
                                <input v-model="source.url" type="url" maxlength="2048" placeholder="https://example.com/careers" required :aria-invalid="Boolean(form.errors[`sources.${index}.url`])">
                                <span v-if="form.errors[`sources.${index}.url`]" class="field-error">{{ form.errors[`sources.${index}.url`] }}</span>
                            </label>
                        </div>
                        <p v-if="form.errors[`sources.${index}.id`]" class="field-error">{{ form.errors[`sources.${index}.id`] }}</p>
                        <div class="source-actions">
                            <label class="checkbox-label"><input v-model="source.enabled" type="checkbox"> Enabled</label>
                            <button type="button" class="button" @click="form.sources.splice(index, 1)">Remove site</button>
                        </div>
                    </fieldset>

                    <button type="button" class="button add-source" @click="form.sources.push({ id: null, name: '', url: '', enabled: true })">Add site</button>
                </fieldset>

                <footer class="editor-actions">
                    <button type="submit" class="button button-primary" :disabled="form.processing">
                        {{ form.processing ? 'Saving…' : (jobType ? 'Save changes' : 'Create job type') }}
                    </button>
                    <Link href="/job-types" class="button">Cancel</Link>
                </footer>
            </form>
        </main>
    </PanelLayout>
</template>

<style scoped>
.edit-page {
    max-width: 60rem;
}

.back-link {
    color: #234b36;
    font-weight: 600;
    text-decoration: none;
}

h1 {
    margin: 0.65rem 0 1.5rem;
    font-size: clamp(2rem, 5vw, 3rem);
    letter-spacing: -0.045em;
}

.type-editor {
    display: grid;
    gap: 1rem;
}

.editor-card {
    min-width: 0;
    padding: 1.2rem clamp(1rem, 4vw, 1.6rem) 1.5rem;
    border: 1px solid #d5dfd5;
    border-radius: 0.75rem;
    margin: 0;
    background: #fff;
}

legend {
    padding: 0 0.25rem;
    font-weight: 650;
}

h2 {
    margin: 1.2rem 0 0.45rem;
    font-size: 0.95rem;
}

.field-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

.field-wide {
    grid-column: 1 / -1;
}

.field {
    display: grid;
    align-content: start;
    gap: 0.35rem;
    font-size: 0.9rem;
    font-weight: 600;
}

.field input, .field textarea {
    min-width: 0;
    padding: 0.6rem 0.75rem;
    border: 1px solid #8a9b8e;
    border-radius: 0.4rem;
    color: inherit;
    background: #fff;
    font: inherit;
    font-weight: normal;
}

.field :is(input, textarea)::placeholder {
    color: #607066;
}

.field textarea {
    resize: vertical;
}

.field [aria-invalid='true'] {
    border-color: #9c2525;
}

.field-hint,
.inherited-list {
    margin: 0;
    color: #45554a;
    font-size: 0.9rem;
    font-weight: normal;
}

.profile-hint,
.additional-sites-hint {
    margin-bottom: 0.85rem;
}

#broader-search-hint {
    margin: 0.4rem 0 0 1.55rem;
}

.inherited-list {
    padding-left: 1.05rem;
    overflow-wrap: anywhere;
}

.error-summary, .field-error {
    margin: 0;
    color: #9c2525;
}

.checkbox-label {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    font-size: 0.9rem;
    font-weight: 600;
}

.checkbox-label input {
    width: 1rem;
    height: 1rem;
    accent-color: #234b36;
}

.source-row {
    min-width: 0;
    padding: 0.75rem;
    border: 1px solid #dce5dc;
    border-radius: 0.45rem;
    margin: 0 0 0.65rem;
}

.source-legend {
    font-size: 0.85rem;
}

.source-actions, .editor-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.55rem;
}

.source-actions {
    justify-content: space-between;
    margin-top: 0.75rem;
}

.add-source {
    margin-top: 0.7rem;
}

@media (max-width: 38rem) {
    .field-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
