<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch, watchEffect } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';
import { usePollWhile } from '../../composables/usePollWhile';

type Agent = {
    value: 'codex' | 'hermes' | 'opencode';
    label: string;
    installed: boolean;
};
type ModelCatalog = {
    models: { id: string; label: string }[];
    error: string | null;
    refreshing: boolean;
};

const props = defineProps<{
    settings: { agent: Agent['value'] | null; agent_model: string | null; max_results: number };
    agents: Agent[];
    modelCatalogs: Record<Agent['value'], ModelCatalog>;
    queueWorkerOnline: boolean;
    coverLetterInstructions: string | null;
    applicationProfile: string | null;
    hasTemplate: boolean;
}>();

const page = usePage();
const form = useForm({
    agent: props.settings.agent ?? '',
    agent_model: props.settings.agent_model ?? '',
    max_results: props.settings.max_results,
});
const selectedAgent = computed(() => props.agents.find((agent) => agent.value === form.agent));
const catalog = computed(() => selectedAgent.value ? props.modelCatalogs[selectedAgent.value.value] : undefined);
const requestedCatalogs = new Set<Agent['value']>();
const requestingCatalog = ref<Agent['value'] | null>(null);
const catalogErrors = reactive<Partial<Record<Agent['value'], string>>>({});
const modelProps = ['modelCatalogs', 'queueWorkerOnline', 'agents'];
const pendingCatalogs = computed(() => Object.values(props.modelCatalogs).some((entry) => entry.refreshing));
const modelLoadError = computed(() => selectedAgent.value ? catalogErrors[selectedAgent.value.value] ?? catalog.value?.error : null);
const selectedModelMissing = computed(() => form.agent_model && !catalog.value?.models.some((model) => model.id === form.agent_model));
const modelStatus = computed(() => {
    const agent = selectedAgent.value;
    if (!agent) return '';
    if (!props.queueWorkerOnline) return 'Queue worker unavailable. Start it to load models.';
    if (!agent.installed) return `Install the ${agent.label} CLI on the queue worker to load its models.`;
    if (catalog.value?.refreshing || requestingCatalog.value === agent.value) return `Loading models from ${agent.label}…`;

    return catalog.value?.models.length ? `Model list loaded from ${agent.label}.` : '';
});

watch(() => form.agent, (agent) => {
    form.agent_model = agent === props.settings.agent ? props.settings.agent_model ?? '' : '';
    form.clearErrors('agent_model');
});
usePollWhile(pendingCatalogs, modelProps);
watchEffect(loadModels, { flush: 'post' });

const instructions = useForm({ cover_letter_instructions: props.coverLetterInstructions ?? '' });
const applicant = useForm({ application_profile: props.applicationProfile ?? '' });
const template = useForm<{ template: File | null }>({ template: null });
const fileInput = ref<HTMLInputElement | null>(null);

function loadModels() {
    const agent = selectedAgent.value;
    if (!agent?.installed || !props.queueWorkerOnline || requestingCatalog.value || requestedCatalogs.has(agent.value)) return;
    if (catalog.value?.models.length) return;

    requestedCatalogs.add(agent.value);
    if (catalog.value?.refreshing) return;

    requestingCatalog.value = agent.value;
    router.post(`/settings/models/${agent.value}`, {}, {
        async: true,
        only: [...modelProps, 'errors'],
        preserveScroll: true,
        errorBag: 'model-catalog',
        onError: (errors) => { catalogErrors[agent.value] = errors.agent_model ?? 'Could not load models.'; },
        onFinish: () => { requestingCatalog.value = null; },
    });
}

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
                                :aria-describedby="form.errors.agent ? 'agent-error' : undefined"
                            >
                                <option value="" disabled>Choose an agent</option>
                                <option v-for="agent in agents" :key="agent.value" :value="agent.value">{{ agent.label }}</option>
                            </select>
                        </div>
                        <small v-if="!selectedAgent && !queueWorkerOnline" class="hint" role="status">Queue worker unavailable.</small>
                        <small v-if="form.errors.agent" id="agent-error" class="field-error">{{ form.errors.agent }}</small>
                    </div>

                    <div v-if="selectedAgent" class="field">
                        <label for="agent-model">Model</label>
                        <div class="select-field">
                            <select
                                id="agent-model" v-model="form.agent_model" class="field-control"
                                :aria-invalid="Boolean(form.errors.agent_model)"
                                :aria-describedby="form.errors.agent_model ? 'model-status model-error' : 'model-status'"
                            >
                                <option value="">Agent default</option>
                                <option v-if="selectedModelMissing" :value="form.agent_model">{{ form.agent_model }} (previous selection)</option>
                                <option v-for="model in catalog?.models" :key="model.id" :value="model.id">
                                    {{ model.label === model.id ? model.id : `${model.label} · ${model.id}` }}
                                </option>
                            </select>
                        </div>
                        <small id="model-status" class="hint" role="status">{{ modelStatus }}</small>
                        <small v-if="modelLoadError && !catalog?.refreshing && requestingCatalog !== selectedAgent.value" class="field-error" role="alert">{{ modelLoadError }}</small>
                        <small v-if="form.errors.agent_model" id="model-error" class="field-error" role="alert">{{ form.errors.agent_model }}</small>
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

                <form
                    class="settings-card applicant-profile" aria-labelledby="applicant-profile-heading"
                    @submit.prevent="applicant.put('/settings/application-profile', { preserveScroll: true })"
                >
                    <h2 id="applicant-profile-heading">Applicant profile</h2>
                    <div class="field">
                        <label for="application-profile">Experience and portfolio</label>
                        <textarea
                            id="application-profile" v-model="applicant.application_profile" class="field-control"
                            rows="7" maxlength="8000" :aria-invalid="Boolean(applicant.errors.application_profile)"
                            :aria-describedby="applicant.errors.application_profile ? 'applicant-profile-hint applicant-profile-error' : 'applicant-profile-hint'"
                        ></textarea>
                        <small id="applicant-profile-hint" class="hint">Use free text. Include relevant skills, specific results, and portfolio links with a short note about your role.</small>
                        <small v-if="applicant.errors.application_profile" id="applicant-profile-error" class="field-error" role="alert">
                            {{ applicant.errors.application_profile }}
                        </small>
                    </div>
                    <footer class="actions">
                        <button class="button button-primary" type="submit" :disabled="applicant.processing">
                            {{ applicant.processing ? 'Saving…' : 'Save applicant profile' }}
                        </button>
                        <p v-if="typeof page.flash.application_profile_status === 'string' && !applicant.isDirty" class="status-message" role="status">
                            {{ page.flash.application_profile_status }}
                        </p>
                    </footer>
                </form>
            </div>
        </main>
    </PanelLayout>
</template>

<style scoped src="./edit.css"></style>
