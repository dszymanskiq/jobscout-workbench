<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import type { JobTypeForm } from './types';

const props = defineProps<{
    jobType: ({ id: number; exclusions: string[] | null } & Omit<JobTypeForm, 'exclusions'>) | null;
    searchSources: { id: number; name: string; url: string; search_url: string | null }[];
}>();

const advanced = ref<HTMLDetailsElement | null>(null);
const form = useForm<JobTypeForm>({
    name: props.jobType?.name ?? '',
    criteria: props.jobType?.criteria ?? '',
    exclusions: [...(props.jobType?.exclusions ?? [])],
    location_rules: props.jobType?.location_rules ?? '',
    allow_other_websites: props.jobType?.allow_other_websites ?? false,
    sources: props.jobType?.sources.map(({ id, name, url, search_instructions, enabled }) => ({
        id, name, url, search_instructions: search_instructions ?? '', enabled,
    })) ?? [],
});

function removeExclusion(index: number) {
    for (let row = index; row < form.exclusions.length; row++) {
        form.clearErrors(`exclusions.${row}`);
    }
    form.clearErrors('exclusions');
    form.exclusions.splice(index, 1);
}

function submit() {
    form.submit(props.jobType ? 'put' : 'post', props.jobType ? `/job-types/${props.jobType.id}` : '/job-types', {
        onError(errors) {
            const websiteError = Object.keys(errors).some(key =>
                key === 'allow_other_websites' || key === 'sources' || key.startsWith('sources.'),
            );

            if (advanced.value && websiteError) advanced.value.open = true;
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
                            <span id="job-type-name-hint" class="field-hint">Use a short job title or category.</span>
                            <input
                                id="job-type-name" v-model="form.name" type="text" maxlength="255" required
                                placeholder="Laravel developer" :aria-invalid="Boolean(form.errors.name)"
                                :aria-describedby="form.errors.name ? 'job-type-name-hint job-type-name-error' : 'job-type-name-hint'"
                            >
                            <span v-if="form.errors.name" id="job-type-name-error" class="field-error">{{ form.errors.name }}</span>
                        </div>
                        <div class="field">
                            <label for="criteria">Search description <span class="optional">(optional)</span></label>
                            <span id="criteria-hint" class="field-hint">Describe the work you want to find. Add examples of roles, duties, or skills if helpful.</span>
                            <textarea
                                id="criteria" v-model="form.criteria" rows="3" maxlength="60000"
                                placeholder="Find roles that build business workflows and API integrations, including implementation and consulting roles."
                                :aria-invalid="Boolean(form.errors.criteria)"
                                :aria-describedby="form.errors.criteria ? 'criteria-hint criteria-error' : 'criteria-hint'"
                            />
                            <span v-if="form.errors.criteria" id="criteria-error" class="field-error">{{ form.errors.criteria }}</span>
                        </div>
                        <div class="field">
                            <label for="location_rules">Accepted locations</label>
                            <span id="location_rules-hint" class="field-hint">Enter one option per line. A job must match at least one option (OR) and all conditions on that line (AND).</span>
                            <textarea
                                id="location_rules" v-model="form.location_rules" rows="3" maxlength="10000"
                                :placeholder="'Hybrid in Warsaw, at most 2 office days per week\nFully remote from Poland'"
                                :aria-invalid="Boolean(form.errors.location_rules)"
                                :aria-describedby="form.errors.location_rules ? 'location_rules-hint location_rules-error' : 'location_rules-hint'"
                            />
                            <span v-if="form.errors.location_rules" id="location_rules-error" class="field-error">{{ form.errors.location_rules }}</span>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="editor-card">
                    <legend>Exclusions</legend>
                    <p class="field-hint">Write one condition per row. Skip jobs that match any of these rules.</p>
                    <p v-if="!form.exclusions.length" class="field-hint exclusion-example">For example, write “Requires more than 3 on-site days per week.”</p>
                    <p v-if="form.errors.exclusions" class="field-error">{{ form.errors.exclusions }}</p>
                    <div v-if="form.exclusions.length" class="exclusions-table">
                        <table aria-label="Exclusions">
                            <thead>
                                <tr><th scope="col">Rule</th><th scope="col">Actions</th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="(_, index) in form.exclusions" :key="index">
                                    <td class="field-cell exclusion-condition">
                                        <textarea
                                            v-model="form.exclusions[index]" rows="2" maxlength="10000" required
                                            placeholder="Requires more than 3 on-site days per week"
                                            :aria-label="`Exclusion ${index + 1} description`"
                                            :aria-invalid="Boolean(form.errors[`exclusions.${index}`])"
                                            :aria-describedby="form.errors[`exclusions.${index}`] ? `exclusion-${index}-error` : undefined"
                                        />
                                        <p v-if="form.errors[`exclusions.${index}`]" :id="`exclusion-${index}-error`" class="field-error">{{ form.errors[`exclusions.${index}`] }}</p>
                                    </td>
                                    <td>
                                        <button type="button" class="button remove-exclusion" :aria-label="`Remove exclusion ${index + 1}`" @click="removeExclusion(index)">Remove</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="button add-exclusion" @click="form.exclusions.push('')">Add exclusion</button>
                </fieldset>

                <details ref="advanced" class="advanced-options">
                    <summary>Advanced options</summary>
                    <div class="advanced-content">
                        <fieldset class="editor-card">
                            <legend>Search websites</legend>
                            <label class="checkbox-label">
                                <input v-model="form.allow_other_websites" type="checkbox" aria-describedby="broader-search-hint">
                                Allow search on other websites
                            </label>
                            <p id="broader-search-hint" class="field-hint">Follow listing and application links to other public websites when they appear on a configured source.</p>
                            <p v-if="form.errors.allow_other_websites" class="field-error">{{ form.errors.allow_other_websites }}</p>

                            <h2>Saved search order</h2>
                            <ol v-if="searchSources.length" class="search-order">
                                <li v-for="source in searchSources" :key="source.id">
                                    <strong>{{ source.name }}</strong> <span>{{ source.search_url ?? source.url }}</span>
                                </li>
                            </ol>
                            <p v-else class="field-hint">Enable shared sources in <Link href="/job-sources">Job sources</Link>.</p>

                            <h2>Additional sources</h2>
                            <p class="field-hint additional-sources-hint">Add a source name and the full URL of its job listings or careers page.</p>
                            <p v-if="form.errors.sources" class="field-error">{{ form.errors.sources }}</p>

                            <fieldset v-for="(source, index) in form.sources" :key="source.id === null ? `new-${index}` : `saved-${source.id}`" class="source-row">
                                <legend class="source-legend">Source {{ index + 1 }}</legend>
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
                                    <div class="field source-instructions">
                                        <label :for="`source-instructions-${index}`">Search instructions <span class="optional">(optional)</span></label>
                                        <span :id="`source-instructions-hint-${index}`" class="field-hint">Describe filters or pagination for this source.</span>
                                        <textarea
                                            :id="`source-instructions-${index}`" v-model="source.search_instructions" rows="3" maxlength="2000"
                                            :aria-invalid="Boolean(form.errors[`sources.${index}.search_instructions`])"
                                            :aria-describedby="form.errors[`sources.${index}.search_instructions`]
                                                ? `source-instructions-hint-${index} source-instructions-error-${index}`
                                                : `source-instructions-hint-${index}`"
                                        />
                                        <span v-if="form.errors[`sources.${index}.search_instructions`]" :id="`source-instructions-error-${index}`" class="field-error">{{ form.errors[`sources.${index}.search_instructions`] }}</span>
                                    </div>
                                </div>
                                <p v-if="form.errors[`sources.${index}.id`]" class="field-error">{{ form.errors[`sources.${index}.id`] }}</p>
                                <div class="source-actions">
                                    <label class="checkbox-label"><input v-model="source.enabled" type="checkbox"> Enabled</label>
                                    <button type="button" class="button" @click="form.sources.splice(index, 1)">Remove source</button>
                                </div>
                            </fieldset>

                            <button type="button" class="button add-source" @click="form.sources.push({ id: null, name: '', url: '', search_instructions: '', enabled: true })">Add source</button>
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

<style scoped src="./form.css"></style>
