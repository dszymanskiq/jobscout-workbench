<script setup lang="ts">
import { Form } from '@inertiajs/vue3';

defineProps<{
    offerId: number;
    sent: boolean;
}>();
</script>

<template>
    <Form
        :action="`/offers/${offerId}/application`" method="patch"
        :transform="() => ({ sent: !sent })" :options="{ preserveScroll: true }"
        v-slot="{ processing }"
    >
        <button type="submit" class="button" :disabled="processing">{{ sent ? 'Undo sent' : 'Mark as sent' }}</button>
    </Form>
</template>
