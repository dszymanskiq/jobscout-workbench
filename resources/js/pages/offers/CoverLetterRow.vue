<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import CoverLetterActions from './CoverLetterActions.vue';
import { isGeneratingCoverLetter, type Offer } from './offer';

defineProps<{
    offer: Offer;
    hasTemplate: boolean;
}>();
</script>

<template>
    <div class="letter-cell">
        <CoverLetterActions v-if="offer.hasCoverLetter" :offer-id="offer.id" :has-template="hasTemplate" />
        <p v-if="isGeneratingCoverLetter(offer.coverLetter?.status)" role="status">
            {{ offer.coverLetter?.status === 'queued' ? 'Waiting for the worker…' : 'Generating the cover letter…' }}
        </p>
        <p v-else-if="offer.coverLetter?.unaided">Employer requires an unaided letter.</p>
        <Form
            v-else-if="!offer.hasCoverLetter"
            :action="`/offers/${offer.id}/cover-letter/generate`" method="post"
            :error-bag="`cover-letter-${offer.id}`" :options="{ preserveScroll: true }"
            v-slot="{ processing, errors }"
        >
            <button type="submit" class="button button-primary" :disabled="processing">
                {{ offer.coverLetter?.status === 'failed' ? 'Retry generation' : 'Generate cover letter' }}
            </button>
            <p v-if="errors.coverLetter" class="letter-error" role="alert">{{ errors.coverLetter }}</p>
        </Form>
        <p v-if="offer.coverLetter?.error" class="letter-error" role="alert">{{ offer.coverLetter.error }}</p>
    </div>
</template>

<style scoped>
.letter-cell {
    min-width: 12rem;
}

.letter-cell p {
    margin: 0.35rem 0 0;
    font-size: 0.85rem;
    white-space: normal;
}

.letter-error {
    color: #9c2525;
}
</style>
