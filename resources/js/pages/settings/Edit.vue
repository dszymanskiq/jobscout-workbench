<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PanelLayout from '../../components/PanelLayout.vue';

type Agent = {
    value: 'codex' | 'hermes' | 'opencode';
    label: string;
    installed: boolean;
};

const props = defineProps<{
    settings: { agent: Agent['value'] | null; max_results: number };
    agents: Agent[];
    hasTemplate: boolean;
}>();

const page = usePage();
const form = useForm({
    agent: props.settings.agent ?? '',
    max_results: props.settings.max_results,
});
const selectedAgent = computed(() => props.agents.find((agent) => agent.value === form.agent));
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
                        <select
                            id="agent" v-model="form.agent" required
                            :aria-invalid="Boolean(form.errors.agent)"
                            :aria-describedby="form.errors.agent ? 'agent-status agent-error' : 'agent-status'"
                        >
                            <option value="" disabled>Choose an agent</option>
                            <option v-for="agent in agents" :key="agent.value" :value="agent.value">{{ agent.label }}</option>
                        </select>
                        <small id="agent-status" class="hint" aria-live="polite">
                            <template v-if="selectedAgent?.installed">CLI found on the app server.</template>
                            <template v-else-if="selectedAgent">{{ selectedAgent.label }} CLI is unavailable on the app server.</template>
                            <template v-else>Each search uses the agent you select here.</template>
                        </small>
                        <small v-if="form.errors.agent" id="agent-error" class="field-error">{{ form.errors.agent }}</small>
                    </div>

                    <div class="field">
                        <label for="max-results">Maximum offers per search</label>
                        <input
                            id="max-results" v-model.number="form.max_results" type="number" min="1" max="4294967295" step="1" required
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

                <form class="settings-card" @submit.prevent="uploadTemplate">
                    <h2>Cover letter template</h2>
                    <div class="field">
                        <label for="template">DOCX template</label>
                        <p id="template-hint" class="hint">Add <code>${cover_letter}</code> once where the letter should appear. The DOCX can be up to 2 MB.</p>
                        <input
                            id="template" ref="fileInput" type="file" accept=".docx" required @change="selectTemplate"
                            :aria-invalid="Boolean(template.errors.template)"
                            :aria-describedby="template.errors.template ? 'template-hint template-error' : 'template-hint'"
                        >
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
            </div>
        </main>
    </PanelLayout>
</template>

<style scoped src="./edit.css"></style>
