<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import CoverLetterActions from './CoverLetterActions.vue';
import { isGeneratingCoverLetter, type Offer } from './offer';

const props = defineProps<{
    offer: Offer;
    hasTemplate: boolean;
    workerOnline: boolean;
    languages: Record<string, string>;
}>();

const languageOptions = ['pl', 'en'];
const language = ref('');
watch(() => props.offer.coverLetterLanguage, (value) => {
    language.value = value && languageOptions.includes(value) ? value : '';
}, { immediate: true });
</script>

<template>
    <div class="letter-cell">
        <CoverLetterActions
            v-if="offer.coverLetterVersion" :offer-id="offer.id" :version="offer.coverLetterVersion" :has-template="hasTemplate"
        />
        <p v-if="isGeneratingCoverLetter(offer.coverLetterStatus) && !workerOnline" role="status">Queue worker unavailable.</p>
        <p v-else-if="offer.coverLetterStatus === 'queued'" role="status">Waiting for the worker…</p>
        <p v-else-if="offer.coverLetterStatus === 'running'" role="status">Generating the cover letter…</p>
        <Form
            v-else
            :action="`/offers/${offer.id}/cover-letter/generate`" method="post"
            :error-bag="`cover-letter-${offer.id}`" :options="{ preserveScroll: true }"
            v-slot="{ processing, errors }"
        >
            <input v-if="offer.coverLetterVersion" type="hidden" name="version" :value="offer.coverLetterVersion">
            <label>
                Letter language
                <select v-model="language" name="cover_letter_language" required :disabled="processing">
                    <option value="" disabled>Choose a language</option>
                    <option v-for="code in languageOptions" :key="code" :value="code">{{ languages[code] }}</option>
                </select>
            </label>
            <p v-if="offer.postingLanguage && language !== offer.postingLanguage" class="posting-language">
                Posting language: {{ languages[offer.postingLanguage] }}
            </p>
            <button type="submit" class="button" :disabled="processing">
                {{ offer.coverLetterVersion ? 'Regenerate' : offer.coverLetterStatus === 'failed' ? 'Retry generation' : 'Generate cover letter' }}
            </button>
            <p v-if="errors.cover_letter_language || errors.posting_language || errors.coverLetter" class="letter-error" role="alert">
                {{ errors.cover_letter_language ?? errors.posting_language ?? errors.coverLetter }}
            </p>
        </Form>
        <p v-if="offer.coverLetterError" class="letter-error" role="alert">{{ offer.coverLetterError }}</p>
    </div>
</template>

<style scoped>
.letter-cell {
    display: grid;
    gap: 0.4rem;
}

.letter-cell form label {
    display: grid;
    gap: 0.25rem;
    margin-bottom: 0.35rem;
    font-weight: 600;
}

.letter-cell form select {
    width: 100%;
    max-width: 13rem;
    box-sizing: border-box;
    padding: 0.45rem;
    border: 1px solid #8a9b8e;
    border-radius: 0.4rem;
    font: inherit;
}

.letter-cell p {
    margin: 0;
    font-size: 0.85rem;
    white-space: normal;
}

.letter-cell .posting-language {
    margin-bottom: 0.35rem;
}

.letter-error {
    color: #9c2525;
}
</style>
