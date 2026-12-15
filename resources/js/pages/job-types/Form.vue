<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobExclusion, JobTypeForm } from './types';

const props = defineProps<{
    jobType: ({ id: number; exclusions: JobExclusion[] | null } & Omit<JobTypeForm, 'exclusions'>) | null;
    globalSources: { id: number; name: string; url: string }[];
}>();

const advanced = ref<HTMLDetailsElement | null>(null);
const form = useForm<JobTypeForm>({
    name: props.jobType?.name ?? '',
    criteria: props.jobType?.criteria ?? '',
    inclusion_examples: props.jobType?.inclusion_examples ?? '',
    exclusions: props.jobType?.exclusions?.map(exclusion => ({ ...exclusion })) ?? [],
    location_rules: props.jobType?.location_rules ?? '',
    verification_notes: props.jobType?.verification_notes ?? '',
    allow_other_websites: props.jobType?.allow_other_websites ?? false,
    sources: props.jobType?.sources.map(({ id, name, url, enabled }) => ({ id, name, url, enabled })) ?? [],
});

const advancedFields = [
    {
        key: 'inclusion_examples', label: 'Additional examples to include',
        hint: 'List extra job titles or responsibilities that match your search.',
        example: 'Backend PHP Developer\nBuild API integrations',
    },
    {
        key: 'location_rules', label: 'Location and work mode',
        hint: 'Specify eligible locations and any limit on time in the office.',
        example: 'Remote from Poland.\nHybrid in Warsaw up to one day a week.',
    },
    {
        key: 'verification_notes', label: 'What to verify',
        hint: 'List facts to check in the posting or on the employer’s website.',
        example: 'Confirm eligibility to work remotely from Poland.\nCheck the application deadline.',
    },
] as const;

function changeExclusionType(index: number, event: Event) {
    const type = (event.target as HTMLSelectElement).value;
    form.exclusions[index] = type === 'onsite_days'
        ? { type: 'onsite_days', max_days: 3 }
        : { type: 'custom', text: '' };
    form.clearErrors(`exclusions.${index}.type`, `exclusions.${index}.text`, `exclusions.${index}.max_days`);
}

function removeExclusion(index: number) {
    for (let row = index; row < form.exclusions.length; row++) {
        form.clearErrors(`exclusions.${row}.type`, `exclusions.${row}.text`, `exclusions.${row}.max_days`);
    }
    form.clearErrors('exclusions');
    form.exclusions.splice(index, 1);
}

function submit() {
    form.submit(props.jobType ? 'put' : 'post', props.jobType ? `/job-types/${props.jobType.id}` : '/job-types', {
        onError(errors) {
            const advancedError = Object.keys(errors).some(key =>
                key === 'allow_other_websites' || key === 'sources' || key.startsWith('sources.')
                || advancedFields.some(field => field.key === key),
            );

            if (advanced.value && advancedError) advanced.value.open = true;
        },
    });
}
</script>

<template>
    <Head :title="jobType ? 'Edit job type' : 'Add job type'" />

    <PanelLayout active="job-types">
        <main class="panel-content edit-page">
            <Link href="/job-types" class="back-link">← Job types</Link>
            <h1>{{ jobType ? 'Edit job type' : 'Add job type' }}</h1>

            <form class="type-editor" novalidate @submit.prevent="submit">
                <p v-if="form.hasErrors" class="error-summary" role="alert">Check the highlighted fields.</p>

                <fieldset class="editor-card">
                    <legend>Search profile</legend>
                    <div class="profile-fields">
                        <div class="field">
                            <label for="job-type-name">Name</label>
                            <span id="job-type-name-hint" class="field-hint">Give this search a short label for the job types list.</span>
                            <input
                                id="job-type-name" v-model="form.name" type="text" maxlength="255" required
                                placeholder="Backend PHP developer" :aria-invalid="Boolean(form.errors.name)"
                                :aria-describedby="form.errors.name ? 'job-type-name-hint job-type-name-error' : 'job-type-name-hint'"
                            >
                            <span v-if="form.errors.name" id="job-type-name-error" class="field-error">{{ form.errors.name }}</span>
                        </div>
                        <div class="field">
                            <label for="criteria">What should we look for?</label>
                            <span id="criteria-hint" class="field-hint">Describe the roles, must-have skills, and nice-to-haves in plain text.</span>
                            <textarea
                                id="criteria" v-model="form.criteria" rows="4" maxlength="10000"
                                :placeholder="'Find PHP and Laravel roles that involve building APIs.\nPrefer experience with MySQL.'"
                                :aria-invalid="Boolean(form.errors.criteria)"
                                :aria-describedby="form.errors.criteria ? 'criteria-hint criteria-error' : 'criteria-hint'"
                            />
                            <span v-if="form.errors.criteria" id="criteria-error" class="field-error">{{ form.errors.criteria }}</span>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="editor-card">
                    <legend>Exclusions</legend>
                    <p class="field-hint">Skip jobs that match any of these rules.</p>
                    <p v-if="!form.exclusions.length" class="field-hint exclusion-example">For example, skip jobs that require more than 3 on-site days per week.</p>
                    <p v-if="form.errors.exclusions" class="field-error">{{ form.errors.exclusions }}</p>
                    <div v-if="form.exclusions.length" class="exclusions-table">
                        <table aria-label="Exclusions">
                            <thead>
                                <tr><th scope="col">Rule</th><th scope="col">Exclude when</th><th scope="col">Actions</th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="(exclusion, index) in form.exclusions" :key="index">
                                    <td class="field-cell">
                                        <select
                                            :value="exclusion.type" :aria-label="`Exclusion ${index + 1} type`"
                                            :aria-invalid="Boolean(form.errors[`exclusions.${index}.type`])"
                                            @change="changeExclusionType(index, $event)"
                                        >
                                            <option value="custom">Custom rule</option>
                                            <option value="onsite_days">On-site days per week</option>
                                        </select>
                                        <p v-if="form.errors[`exclusions.${index}.type`]" class="field-error">{{ form.errors[`exclusions.${index}.type`] }}</p>
                                    </td>
                                    <td class="field-cell exclusion-condition">
                                        <template v-if="exclusion.type === 'onsite_days'">
                                            <div class="days-limit">
                                                <span>More than</span>
                                                <input
                                                    v-model.number="exclusion.max_days" type="number" min="0" max="7" step="1" required
                                                    :aria-label="`Maximum on-site days for exclusion ${index + 1}`"
                                                    :aria-invalid="Boolean(form.errors[`exclusions.${index}.max_days`])"
                                                >
                                                <span>days per week on-site</span>
                                            </div>
                                            <p v-if="form.errors[`exclusions.${index}.max_days`]" class="field-error">{{ form.errors[`exclusions.${index}.max_days`] }}</p>
                                        </template>
                                        <template v-else>
                                            <textarea
                                                v-model="exclusion.text" rows="2" maxlength="10000" required placeholder="Requires a driving licence"
                                                :aria-label="`Exclusion ${index + 1} description`"
                                                :aria-invalid="Boolean(form.errors[`exclusions.${index}.text`])"
                                            />
                                            <p v-if="form.errors[`exclusions.${index}.text`]" class="field-error">{{ form.errors[`exclusions.${index}.text`] }}</p>
                                        </template>
                                    </td>
                                    <td>
                                        <button type="button" class="button remove-exclusion" :aria-label="`Remove exclusion ${index + 1}`" @click="removeExclusion(index)">Remove</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="button add-source" @click="form.exclusions.push({ type: 'custom', text: '' })">Add exclusion</button>
                </fieldset>

                <details ref="advanced" class="advanced-options">
                    <summary>Advanced options</summary>
                    <div class="advanced-content">
                        <fieldset class="editor-card">
                            <legend>Search details</legend>
                            <div class="field-grid">
                                <div v-for="field in advancedFields" :key="field.key" class="field">
                                    <label :for="field.key">{{ field.label }}</label>
                                    <span :id="`${field.key}-hint`" class="field-hint">{{ field.hint }}</span>
                                    <textarea
                                        :id="field.key" v-model="form[field.key]" rows="3" maxlength="10000"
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
                    </div>
                </details>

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

.profile-fields, .field-grid, .advanced-content {
    display: grid;
    gap: 1rem;
}

.field-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.field {
    display: grid;
    align-content: start;
    gap: 0.35rem;
    font-size: 0.9rem;
    font-weight: 600;
}

.field :is(input, textarea), .field-cell :is(input, textarea, select) {
    min-width: 0;
    padding: 0.6rem 0.75rem;
    border: 1px solid #8a9b8e;
    border-radius: 0.4rem;
    color: inherit;
    background: #fff;
    font: inherit;
    font-weight: normal;
}

:is(.field, .field-cell) :is(input, textarea)::placeholder {
    color: #607066;
}

:is(.field, .field-cell) textarea {
    resize: vertical;
}

:is(.field, .field-cell) [aria-invalid='true'] {
    border-color: #9c2525;
}

.field-hint,
.inherited-list {
    margin: 0;
    color: #45554a;
    font-size: 0.9rem;
    font-weight: normal;
}

.additional-sites-hint {
    margin-bottom: 0.85rem;
}

.exclusion-example {
    margin-top: 0.3rem;
}

.exclusions-table {
    margin-top: 0.7rem;
    font-size: 0.9rem;
}

.exclusions-table table {
    width: 100%;
    border-collapse: collapse;
}

.exclusions-table th, .exclusions-table td {
    padding: 0.6rem 0.45rem;
    text-align: left;
    vertical-align: top;
}

.exclusions-table th:first-child {
    width: 30%;
}

.exclusions-table tbody tr {
    border-top: 1px solid #dce5dc;
}

.field-cell :is(select, textarea) {
    width: 100%;
    box-sizing: border-box;
}

.days-limit {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.days-limit input {
    width: 4.2rem;
    box-sizing: border-box;
}

.remove-exclusion {
    min-height: 2.4rem;
    padding: 0.35rem 0.6rem;
    font-size: 0.85rem;
}

.advanced-options {
    border: 1px solid #d5dfd5;
    border-radius: 0.75rem;
    background: #fff;
}

.advanced-options summary {
    padding: 0.9rem 1.2rem;
    font-weight: 650;
    cursor: pointer;
}

.advanced-content {
    padding: 0 1rem 1rem;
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

    .exclusions-table :is(table, tbody) {
        display: block;
    }

    .exclusions-table thead {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
    }

    .exclusions-table tbody tr {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 0.45rem;
        padding: 0.65rem 0;
    }

    .exclusions-table td {
        padding: 0;
    }

    .exclusion-condition {
        grid-row: 2;
        grid-column: 1 / -1;
    }
}
</style>
