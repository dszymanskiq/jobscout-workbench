<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';

type Agent = {
    value: 'codex' | 'hermes' | 'opencode';
    label: string;
    status: 'available' | 'installed' | 'missing' | 'sign_in_required' | 'check_failed';
};

const props = defineProps<{
    settings: { agent: Agent['value'] | null; max_results: number };
    agents: Agent[];
    queueWorkerOnline: boolean;
    coverLetterInstructions: string | null;
    hasTemplate: boolean;
}>();

const page = usePage();
const form = useForm({
    agent: props.settings.agent ?? '',
    max_results: props.settings.max_results,
});
const selectedAgent = computed(() => props.agents.find((agent) => agent.value === form.agent));
const instructions = useForm({ cover_letter_instructions: props.coverLetterInstructions ?? '' });
const template = useForm<{ template: File | null }>({ template: null });
const fileInput = ref<HTMLInputElement | null>(null);

function selectTemplate(event: Event) {
    template.template = (event.target as HTMLInputElement).files?.item(0) ?? null;
    template.clearErrors();
}

function uploadTemplate() {
    template.post('/settings/cover-letter-template', {
        preserveScroll: true,
        onSuccess: () => {
            template.reset();
            if (fileInput.value) fileInput.value.value = '';
        },
    });
}
</script>

<template>
    <Head title="Settings" />

    <PanelLayout active="settings">
        <main class="panel-content settings-page">
            <h1>Settings</h1>

            <div class="settings-grid">
                <form class="settings-card" @submit.prevent="form.put('/settings', { preserveScroll: true })">
                    <h2>Job search</h2>

                    <div class="field">
                        <label for="agent">Coding agent</label>
                        <div class="select-field">
                            <select
                                id="agent" v-model="form.agent" class="field-control" required
                                :aria-invalid="Boolean(form.errors.agent)"
                                :aria-describedby="form.errors.agent ? 'agent-status agent-error' : 'agent-status'"
                            >
                                <option value="" disabled>Choose an agent</option>
                                <option v-for="agent in agents" :key="agent.value" :value="agent.value">{{ agent.label }}</option>
                            </select>
                        </div>
                        <small id="agent-status" class="hint" aria-live="polite">
                            <template v-if="!queueWorkerOnline">Queue worker unavailable.</template>
                            <template v-else-if="selectedAgent?.status === 'available'">{{ selectedAgent.label }} is signed in on the queue worker.</template>
                            <template v-else-if="selectedAgent?.status === 'installed'">{{ selectedAgent.label }} CLI is installed on the queue worker. Its login is checked when a task runs.</template>
                            <template v-else-if="selectedAgent?.status === 'sign_in_required'">Sign in to {{ selectedAgent.label }} on the queue worker.</template>
                            <template v-else-if="selectedAgent?.status === 'check_failed'">Could not check {{ selectedAgent.label }}. Check the worker’s agent configuration.</template>
                            <template v-else-if="selectedAgent">Install {{ selectedAgent.label }} on the queue worker.</template>
                        </small>
                        <small v-if="form.errors.agent" id="agent-error" class="field-error">{{ form.errors.agent }}</small>
                    </div>

                    <div class="field">
                        <label for="max-results">Maximum offers per search</label>
                        <input
                            id="max-results" v-model.number="form.max_results" class="field-control"
                            type="number" min="1" max="4294967295" step="1" required
                            :aria-invalid="Boolean(form.errors.max_results)"
                            :aria-describedby="form.errors.max_results ? 'max-results-hint max-results-error' : 'max-results-hint'"
                        >
                        <small id="max-results-hint" class="hint">A search stops when it saves this many new, verified offers.</small>
                        <small v-if="form.errors.max_results" id="max-results-error" class="field-error">{{ form.errors.max_results }}</small>
                    </div>

                    <footer class="actions">
                        <button class="button button-primary" type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Saving…' : 'Save settings' }}
                        </button>
                        <p v-if="typeof page.flash.status === 'string' && !form.isDirty" class="status-message" role="status">{{ page.flash.status }}</p>
                    </footer>
                </form>

                <section class="settings-card" aria-labelledby="cover-letters-heading">
                    <h2 id="cover-letters-heading">Cover letters</h2>
                    <form class="card-form" @submit.prevent="instructions.put('/settings/cover-letter-instructions', { preserveScroll: true })">
                        <div class="field">
                            <label for="cover-letter-instructions">Writing instructions</label>
                            <textarea
                                id="cover-letter-instructions" v-model="instructions.cover_letter_instructions"
                                class="field-control" rows="4" maxlength="4000"
                                placeholder="For example, write three short paragraphs and mention one relevant project."
                                :aria-invalid="Boolean(instructions.errors.cover_letter_instructions)"
                                :aria-describedby="instructions.errors.cover_letter_instructions ? 'instructions-hint instructions-error' : 'instructions-hint'"
                            ></textarea>
                            <small id="instructions-hint" class="hint">These instructions guide the letter text used for both copying and PDF export.</small>
                            <small v-if="instructions.errors.cover_letter_instructions" id="instructions-error" class="field-error" role="alert">{{ instructions.errors.cover_letter_instructions }}</small>
                        </div>
                        <footer class="actions">
                            <button class="button button-primary" type="submit" :disabled="instructions.processing">
                                {{ instructions.processing ? 'Saving…' : 'Save instructions' }}
                            </button>
                            <p v-if="typeof page.flash.instructions_status === 'string' && !instructions.isDirty" class="status-message" role="status">{{ page.flash.instructions_status }}</p>
                        </footer>
                    </form>

                    <form class="card-form template-form" @submit.prevent="uploadTemplate">
                        <div class="field">
                            <label for="template">DOCX template</label>
                            <input
                                id="template" ref="fileInput" class="field-control" type="file" accept=".docx" required @change="selectTemplate"
                                :aria-invalid="Boolean(template.errors.template)"
                                :aria-describedby="template.errors.template ? 'template-hint template-error' : 'template-hint'"
                            >
                            <p id="template-hint" class="hint">Add <code>${cover_letter}</code> once where the letter should appear. The DOCX can be up to 2 MB.</p>
                            <small v-if="template.errors.template" id="template-error" class="field-error" role="alert">{{ template.errors.template }}</small>
                        </div>
                        <footer class="actions">
                            <button class="button button-primary" type="submit" :disabled="template.processing">
                                {{ template.processing ? 'Uploading…' : hasTemplate ? 'Replace template' : 'Save template' }}
                            </button>
                            <a v-if="hasTemplate" class="button" href="/settings/cover-letter-template/preview">Download PDF preview</a>
                        </footer>
                        <p v-if="typeof page.flash.template_status === 'string'" class="status-message" role="status">{{ page.flash.template_status }}</p>
                        <p v-if="typeof page.flash.template_error === 'string'" class="field-error" role="alert">{{ page.flash.template_error }}</p>
                    </form>
                </section>
            </div>
        </main>
    </PanelLayout>
</template>

<style scoped src="./edit.css"></style>
