<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import type { Offer } from './offer';

defineProps<{
    offerId: number;
    reviewStatus: Offer['reviewStatus'];
}>();
</script>

<template>
    <Form
        :action="`/offers/${offerId}/review`" method="patch"
        :transform="() => ({ review_status: reviewStatus === 'skipped' ? 'incoming' : 'skipped' })"
        :options="{ preserveScroll: true }"
        v-slot="{ processing }"
    >
        <button type="submit" class="button" :disabled="processing">
            {{ reviewStatus === 'skipped' ? 'Undo skip' : 'Skip offer' }}
        </button>
    </Form>
    <span v-if="reviewStatus === 'skipped'" class="secondary">Skipped</span>
</template>
