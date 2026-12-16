<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { reviewStatusLabels, type ReviewStatus } from './offer';

defineProps<{
    offerId: number;
    reviewStatus: ReviewStatus;
}>();
</script>

<template>
    <Form
        :action="`/offers/${offerId}/review`" method="patch"
        :error-bag="`offer-review-${offerId}`"
        :options="{ preserveScroll: true }"
        v-slot="{ processing, errors, submit }"
    >
        <select name="review_status" aria-label="Review status" :value="reviewStatus" :disabled="processing" @change="submit()">
            <option v-for="(label, value) in reviewStatusLabels" :key="value" :value="value">{{ label }}</option>
        </select>
        <p v-if="errors.review_status" role="alert">{{ errors.review_status }}</p>
    </Form>
</template>

<style scoped>
select {
    max-width: 100%;
    min-height: 2.75rem;
    padding: 0.4rem 0.55rem;
    border: 1px solid #8a9b8e;
    border-radius: 0.4rem;
    background: #fff;
    color: inherit;
    font: inherit;
}

p {
    margin: 0.35rem 0 0;
    color: #9c2525;
    font-size: 0.85rem;
}
</style>
