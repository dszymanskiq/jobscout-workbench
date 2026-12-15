<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';

type Agent = {
    value: 'codex' | 'hermes' | 'opencode';
    label: string;
    supports_profile: boolean;
    installed: boolean;
};

type Settings = {
    agent: Agent['value'] | null;
    agent_profile: string | null;
    agent_model: string | null;
    max_results: number;
    search_languages: string | null;
    contract_preferences: string | null;
    candidate_facts: string | null;
    letter_style: string | null;
    candidate_name: string | null;
    candidate_contact: string | null;
    letter_branding: string | null;
};

const props = defineProps<{
    settings: Settings;
    agents: Agent[];
}>();

const page = usePage();
const form = useForm({
    ...props.settings,
    agent: props.settings.agent ?? '',
});
const selectedAgent = computed(() => props.agents.find((agent) => agent.value === form.agent));

const letterFields = [
    { key: 'candidate_facts', label: 'Candidate facts', hint: 'Add experience, skills, and examples the letter can cite.', max: 12000, rows: 4 },
    { key: 'letter_style', label: 'Letter style', hint: 'For example, write three short paragraphs in a direct tone.', max: 2000, rows: 2 },
    { key: 'candidate_name', label: 'Name', hint: 'Used in the signature and PDF header.', max: 255, rows: 0 },
    { key: 'candidate_contact', label: 'Contact details', hint: 'Add the email, phone, or links to show on the PDF.', max: 1000, rows: 2 },
    { key: 'letter_branding', label: 'PDF header text', hint: 'For example, a professional title or business name.', max: 255, rows: 0 },
] as const;

function changeAgent() {
    const isSavedAgent = form.agent === props.settings.agent;
    form.agent_model = isSavedAgent ? props.settings.agent_model : null;
    form.agent_profile = isSavedAgent ? props.settings.agent_profile : null;
    form.clearErrors('agent', 'agent_model', 'agent_profile');
}

function submit() {
    form.put('/settings', { preserveScroll: true });
}
</script>

<template>
    <Head title="Settings" />

    <PanelLayout active="settings">
        <main class="panel-content settings-page">
            <h1>Settings</h1>

            <form class="settings-form" @submit.prevent="submit">
                <section class="settings-card" aria-labelledby="search-heading">
                    <h2 id="search-heading">Job search</h2>

                    <div class="field">
                        <label for="agent">Coding agent</label>
                        <select
                            id="agent" v-model="form.agent" required @change="changeAgent"
                            :aria-invalid="Boolean(form.errors.agent)" aria-describedby="agent-status agent-error"
                        >
                            <option value="" disabled>Choose an agent</option>
                            <option v-for="agent in agents" :key="agent.value" :value="agent.value">{{ agent.label }}</option>
                        </select>
                        <small id="agent-status" class="hint" aria-live="polite">
                            <template v-if="selectedAgent?.installed">CLI found on the app server. Credentials are checked when a search starts.</template>
                            <template v-else-if="selectedAgent">{{ selectedAgent.label }} CLI is unavailable on the app server.</template>
                            <template v-else>Each search uses the agent you select here.</template>
                        </small>
                        <small v-if="form.errors.agent" id="agent-error" class="field-error">{{ form.errors.agent }}</small>
                    </div>

                    <div v-if="selectedAgent?.supports_profile" class="field">
                        <label for="agent-profile">Profile <span class="optional">(optional)</span></label>
                        <input
                            id="agent-profile" v-model="form.agent_profile" maxlength="128" placeholder="Runtime default"
                            :aria-invalid="Boolean(form.errors.agent_profile)" aria-describedby="agent-profile-hint agent-profile-error"
                        >
                        <small id="agent-profile-hint" class="hint">Enter the name of a profile configured for {{ selectedAgent.label }}.</small>
                        <small v-if="form.errors.agent_profile" id="agent-profile-error" class="field-error">{{ form.errors.agent_profile }}</small>
                    </div>

                    <div v-if="selectedAgent" class="field">
                        <label for="agent-model">Model <span class="optional">(optional)</span></label>
                        <input
                            id="agent-model" v-model="form.agent_model" maxlength="255" placeholder="Runtime default"
                            :aria-invalid="Boolean(form.errors.agent_model)" aria-describedby="agent-model-hint agent-model-error"
                        >
                        <small id="agent-model-hint" class="hint">
                            {{ selectedAgent.value === 'opencode' ? 'Use the provider/model identifier.' : 'Enter a model identifier supported by this agent.' }}
                        </small>
                        <small v-if="form.errors.agent_model" id="agent-model-error" class="field-error">{{ form.errors.agent_model }}</small>
                    </div>

                    <div class="field">
                        <label for="max-results">Maximum offers per search</label>
                        <input
                            id="max-results" v-model.number="form.max_results" type="number" min="1" max="4294967295" step="1" required
                            :aria-invalid="Boolean(form.errors.max_results)" aria-describedby="max-results-hint max-results-error"
                        >
                        <small id="max-results-hint" class="hint">A search stops when it saves this many new, verified offers.</small>
                        <small v-if="form.errors.max_results" id="max-results-error" class="field-error">{{ form.errors.max_results }}</small>
                    </div>

                    <div class="field">
                        <label for="search-languages">Search languages <span class="optional">(optional)</span></label>
                        <textarea
                            id="search-languages" v-model="form.search_languages" rows="2" maxlength="1000" placeholder="For example, Polish or English"
                            :aria-invalid="Boolean(form.errors.search_languages)" aria-describedby="search-languages-error"
                        ></textarea>
                        <small v-if="form.errors.search_languages" id="search-languages-error" class="field-error">{{ form.errors.search_languages }}</small>
                    </div>

                    <div class="field">
                        <label for="contract-preferences">Contract preferences <span class="optional">(optional)</span></label>
                        <textarea
                            id="contract-preferences" v-model="form.contract_preferences" rows="2" maxlength="1000" placeholder="For example, prefer UoP and also consider B2B"
                            :aria-invalid="Boolean(form.errors.contract_preferences)" aria-describedby="contract-preferences-error"
                        ></textarea>
                        <small v-if="form.errors.contract_preferences" id="contract-preferences-error" class="field-error">{{ form.errors.contract_preferences }}</small>
                    </div>
                </section>

                <section class="settings-card" aria-labelledby="letters-heading">
                    <h2 id="letters-heading">Cover letter preferences</h2>

                    <div v-for="field in letterFields" :key="field.key" class="field">
                        <label :for="field.key">{{ field.label }} <span class="optional">(optional)</span></label>
                        <textarea
                            v-if="field.rows" :id="field.key" v-model="form[field.key]" :rows="field.rows" :maxlength="field.max"
                            :aria-invalid="Boolean(form.errors[field.key])" :aria-describedby="`${field.key}-hint ${field.key}-error`"
                        ></textarea>
                        <input
                            v-else :id="field.key" v-model="form[field.key]" :maxlength="field.max"
                            :aria-invalid="Boolean(form.errors[field.key])" :aria-describedby="`${field.key}-hint ${field.key}-error`"
                        >
                        <small :id="`${field.key}-hint`" class="hint">{{ field.hint }}</small>
                        <small v-if="form.errors[field.key]" :id="`${field.key}-error`" class="field-error">{{ form.errors[field.key] }}</small>
                    </div>
                </section>

                <footer class="actions">
                    <button class="button button-primary" type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving…' : 'Save settings' }}
                    </button>
                    <p v-if="form.hasErrors" class="field-error" role="alert">Check the highlighted fields.</p>
                    <p v-else-if="typeof page.flash.status === 'string' && !form.isDirty" class="status-message" role="status">{{ page.flash.status }}</p>
                </footer>
            </form>
        </main>
    </PanelLayout>
</template>

<style scoped src="./edit.css"></style>
