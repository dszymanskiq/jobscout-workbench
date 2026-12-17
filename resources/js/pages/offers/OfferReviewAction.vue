<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useId, useTemplateRef } from 'vue';
import { reviewStatusLabels, type ReviewStatus } from './offer';

defineProps<{
    offerId: number;
    reviewStatus: ReviewStatus;
}>();

const choicesId = useId();
const choices = useTemplateRef<HTMLElement>('choices');
</script>

<template>
    <Form
        :action="`/offers/${offerId}/review`" method="patch"
        :error-bag="`offer-review-${offerId}`"
        :options="{ preserveScroll: true }"
        @success="choices?.hidePopover()"
        v-slot="{ processing, errors }"
    >
        <button
            type="button" class="button review-trigger" :popovertarget="choicesId"
            :aria-label="`Review status: ${reviewStatusLabels[reviewStatus]}`" :disabled="processing"
        >
            {{ reviewStatusLabels[reviewStatus] }}
            <span class="chevron" aria-hidden="true"></span>
        </button>
        <div :id="choicesId" ref="choices" popover class="panel-card review-choices" role="group" aria-label="Review status">
            <button
                v-for="(label, value) in reviewStatusLabels" :key="value" type="submit"
                name="review_status" :value="value" :aria-pressed="value === reviewStatus" :disabled="processing"
            >{{ label }}</button>
            <p v-if="errors.review_status" role="alert">{{ errors.review_status }}</p>
        </div>
    </Form>
</template>

<style scoped>
.review-trigger {
    gap: 0.45rem;
    min-height: 1.8rem;
    padding: 0.2rem 0.45rem;
    font-size: 0.8rem;
}

.chevron {
    width: 0.35rem;
    height: 0.35rem;
    border-right: 1px solid currentColor;
    border-bottom: 1px solid currentColor;
    transform: translateY(-0.1rem) rotate(45deg);
}

.review-choices {
    min-width: 8rem;
    padding: 0.25rem;
    color: inherit;
    box-shadow: 0 0.35rem 1rem #17241d21;
}

.review-choices:popover-open {
    display: grid;
}

@supports (position-area: block-end) {
    .review-choices {
        inset: auto;
        margin: 0.25rem 0;
        position-area: block-end span-inline-end;
        position-try-fallbacks: flip-block, flip-inline, flip-block flip-inline;
        justify-self: start;
    }
}

.review-choices button {
    padding: 0.5rem 0.65rem;
    border: 0;
    border-radius: 0.4rem;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.review-choices button:is(:hover, [aria-pressed='true']) {
    background: #edf2eb;
}

p {
    margin: 0.35rem 0 0;
    color: #9c2525;
    font-size: 0.85rem;
}
</style>
