<script setup lang="ts">
import { computed, ref } from 'vue';

const props = defineProps<{
    offerId: number;
    version: string;
    hasTemplate: boolean;
}>();

const status = ref('');
const copying = ref(false);
const path = computed(() => `/offers/${props.offerId}/cover-letter`);

async function fetchBody() {
    const response = await fetch(`${path.value}/text?version=${props.version}`);
    if (response.status === 409) {
        status.value = 'The saved draft has changed. Refresh Offers to use the current draft.';
    }

    if (!response.ok || !response.headers.get('Content-Type')?.startsWith('text/plain')) {
        throw new Error('The saved draft is unavailable.');
    }

    return response.text();
}

async function copy() {
    copying.value = true;
    status.value = '';

    try {
        if (navigator.clipboard.write && typeof ClipboardItem !== 'undefined') {
            await navigator.clipboard.write([new ClipboardItem({
                'text/plain': fetchBody().then((text) => new Blob([text], { type: 'text/plain' })),
            })]);
        } else {
            await navigator.clipboard.writeText(await fetchBody());
        }

        status.value = 'Copied.';
    } catch {
        status.value ||= 'Could not copy. Select the saved draft in the offer to copy it manually.';
    } finally {
        copying.value = false;
    }
}
</script>

<template>
    <div class="letter-actions">
        <button class="button" type="button" :disabled="copying" @click="copy">Copy cover letter</button>
        <a v-if="hasTemplate" class="button" :href="`${path}/pdf?version=${version}`">Download PDF</a>
        <span v-if="status" role="status">{{ status }}</span>
    </div>
</template>

<style scoped>
.letter-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
}

.letter-actions span {
    flex-basis: 100%;
    font-size: 0.85rem;
    white-space: normal;
}
</style>
