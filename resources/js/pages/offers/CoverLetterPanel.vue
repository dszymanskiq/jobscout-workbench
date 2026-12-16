<script setup lang="ts">
import { Link, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CoverLetterActions from './CoverLetterActions.vue';
import { isGeneratingCoverLetter, type CoverLetter } from './offer';

const props = defineProps<{
    offerId: number;
    letter: CoverLetter;
    hasTemplate: boolean;
    workerOnline: boolean;
}>();

const page = usePage();
const path = computed(() => `/offers/${props.offerId}/cover-letter`);
const generation = useForm({ revision_id: props.letter.saved?.id ?? null });
const edit = useForm({ revision_id: 0, cover_letter_body: '' });
const busy = computed(() => isGeneratingCoverLetter(props.letter.status));
const length = computed(() => Array.from(edit.cover_letter_body).length);
const { start, stop } = usePoll(2000, { only: ['coverLetter', 'queueWorkerOnline'] }, { autoStart: false });

watch(busy, (value) => value ? start() : stop(), { immediate: true });
watch(() => props.letter.saved?.id, () => {
    generation.revision_id = props.letter.saved?.id ?? null;
    if (!edit.isDirty) {
        loadSavedDraft();
    }
}, { immediate: true });

function loadSavedDraft() {
    edit.defaults({ revision_id: props.letter.saved?.id ?? 0, cover_letter_body: props.letter.saved?.body ?? '' }).reset().clearErrors();
}
</script>

<template>
    <div class="letter-panel">
        <h2 id="cover-letter-heading">Cover letter</h2>

        <p v-if="letter.unaided">The employer asks applicants to write their own letter without assistance.</p>
        <form v-else class="letter-form" @submit.prevent="generation.post(`${path}/generate`, { preserveScroll: true })">
            <button type="submit" class="button button-primary" :disabled="busy || generation.processing || edit.isDirty">
                {{ letter.saved ? 'Regenerate' : 'Generate cover letter' }}
            </button>
        </form>

        <p v-if="busy && !workerOnline" role="status">Queue worker unavailable.</p>
        <p v-else-if="letter.status === 'queued'" role="status">Waiting for the worker…</p>
        <p v-else-if="letter.status === 'running'" role="status">Generating the cover letter…</p>
        <p v-if="page.props.errors.coverLetter || letter.error" class="letter-error" role="alert">
            {{ page.props.errors.coverLetter ?? letter.error }}
        </p>
        <p v-if="typeof page.flash.cover_letter_error === 'string'" class="letter-error" role="alert">{{ page.flash.cover_letter_error }}</p>

        <template v-if="letter.saved">
            <form class="letter-edit" @submit.prevent="edit.put(path, { preserveScroll: true, onSuccess: loadSavedDraft })">
                <label for="cover-letter-body">Saved draft · {{ letter.saved.language }}</label>
                <textarea id="cover-letter-body" v-model="edit.cover_letter_body" :readonly="busy" rows="9" />
                <p class="letter-hint">
                    {{ length }} characters · {{ letter.employerLimit ? `Employer limit ${letter.employerLimit}` : 'Employer limit unknown' }}
                </p>
                <p v-if="edit.errors.cover_letter_body" class="letter-error" role="alert">{{ edit.errors.cover_letter_body }}</p>
                <div v-if="edit.isDirty" class="letter-edit-actions">
                    <button
                        class="button button-primary" type="submit"
                        :disabled="busy || edit.processing || edit.revision_id !== letter.saved.id || !edit.cover_letter_body.trim() || length > letter.maxLength"
                    >
                        Save changes
                    </button>
                    <button class="button" type="button" :disabled="edit.processing" @click="loadSavedDraft">Discard edits</button>
                </div>
            </form>
            <CoverLetterActions
                v-if="!edit.isDirty" :offer-id="offerId" :revision-id="letter.saved.id" :has-template="hasTemplate" :body="letter.saved.body"
            />
            <p v-if="!hasTemplate" class="letter-hint"><Link href="/settings">Upload a DOCX template</Link> to download a PDF.</p>
        </template>
    </div>
</template>

<style scoped src="./cover-letter.css"></style>
