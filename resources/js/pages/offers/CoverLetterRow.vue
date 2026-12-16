<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import CoverLetterActions from './CoverLetterActions.vue';
import { isGeneratingCoverLetter, type Offer } from './offer';

defineProps<{
    offer: Offer;
    hasTemplate: boolean;
    workerOnline: boolean;
}>();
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
            <label v-if="!offer.postingLanguage">
                Posting language code
                <input name="posting_language" required maxlength="3" placeholder="e.g. pl for Polish" autocapitalize="off" spellcheck="false">
            </label>
            <button type="submit" class="button" :disabled="processing">
                {{ offer.coverLetterVersion ? 'Regenerate' : offer.coverLetterStatus === 'failed' ? 'Retry generation' : 'Generate cover letter' }}
            </button>
            <p v-if="errors.posting_language || errors.coverLetter" class="letter-error" role="alert">
                {{ errors.posting_language ?? errors.coverLetter }}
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

.letter-cell form input:not([type='hidden']) {
    width: 100%;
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

.letter-error {
    color: #9c2525;
}
</style>
