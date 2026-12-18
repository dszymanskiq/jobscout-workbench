<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, useId, useTemplateRef, watch } from 'vue';
import { offerStatusLabels, webLink, type Offer, type OfferStatus } from './offer';

const props = defineProps<{
    offer: Pick<Offer, 'id' | 'title' | 'status' | 'application' | 'url'>;
}>();

const dialog = useTemplateRef<HTMLDialogElement>('applicationDialog');
const statusErrorId = useId();
const selection = ref(props.offer.status);
const form = useForm<{ sent: boolean; status: Exclude<OfferStatus, 'applied'> | null; proposed_rate: string; notes: string }>({
    sent: false,
    status: null,
    proposed_rate: '',
    notes: '',
});
const applicationUrl = computed(() => webLink(props.offer.application?.url));
const listingUrl = computed(() => webLink(props.offer.url));

function resetSelection() {
    selection.value = props.offer.status;
}

watch(() => props.offer.status, resetSelection);

function changeStatus() {
    form.resetAndClearErrors();
    if (selection.value === 'applied') {
        dialog.value?.showModal();
        return;
    }

    saveStatus(selection.value);
}

function saveStatus(status: OfferStatus) {
    form.sent = status === 'applied';
    form.status = status === 'applied' ? null : status;
    form.patch(`/offers/${props.offer.id}/application`, {
        errorBag: `application-${props.offer.id}`,
        preserveScroll: true,
        onSuccess: () => dialog.value?.close(),
        onFinish: () => {
            if (!dialog.value?.open) resetSelection();
        },
    });
}
</script>

<template>
    <select
        v-model="selection" class="offer-status-select" :class="{ 'is-applied': offer.status === 'applied' }"
        :aria-label="`Status for ${offer.title}`" :disabled="form.processing" :aria-invalid="Boolean(form.errors.status)"
        :aria-describedby="form.errors.status ? statusErrorId : undefined" @change="changeStatus"
    >
        <option v-for="(label, value) in offerStatusLabels" :key="value" :value="value">{{ label }}</option>
    </select>
    <p v-if="form.errors.status" :id="statusErrorId" class="status-error" role="alert">{{ form.errors.status }}</p>

    <Teleport to="body">
        <dialog
            ref="applicationDialog" class="panel-card application-dialog"
            :aria-labelledby="`application-title-${offer.id}`" :aria-describedby="`application-description-${offer.id}`"
            @cancel="form.processing && $event.preventDefault()" @close="resetSelection"
        >
            <form @submit.prevent="saveStatus('applied')">
                <header>
                    <h2 :id="`application-title-${offer.id}`">Record application</h2>
                    <p class="role-title">{{ offer.title }}</p>
                    <p :id="`application-description-${offer.id}`">Confirm after you send your application.</p>
                    <a v-if="applicationUrl || listingUrl" :href="applicationUrl ?? listingUrl" target="_blank" rel="noopener noreferrer">
                        {{ applicationUrl ? 'Open application page' : 'Open listing' }}
                    </a>
                </header>
                <div class="field">
                    <label :for="`application-rate-${offer.id}`">Proposed rate <span>(optional)</span></label>
                    <input
                        :id="`application-rate-${offer.id}`" v-model="form.proposed_rate" maxlength="255"
                        placeholder="e.g. 150 PLN/hour net" :aria-invalid="Boolean(form.errors.proposed_rate)"
                        :aria-describedby="form.errors.proposed_rate ? `application-rate-error-${offer.id}` : undefined"
                    >
                    <p v-if="form.errors.proposed_rate" :id="`application-rate-error-${offer.id}`" class="error" role="alert">
                        {{ form.errors.proposed_rate }}
                    </p>
                </div>
                <div class="field">
                    <label :for="`application-notes-${offer.id}`">Additional notes <span>(optional)</span></label>
                    <textarea
                        :id="`application-notes-${offer.id}`" v-model="form.notes" rows="4" maxlength="4000"
                        :aria-invalid="Boolean(form.errors.notes)"
                        :aria-describedby="form.errors.notes ? `application-notes-error-${offer.id}` : undefined"
                    ></textarea>
                    <p v-if="form.errors.notes" :id="`application-notes-error-${offer.id}`" class="error" role="alert">
                        {{ form.errors.notes }}
                    </p>
                </div>
                <footer>
                    <button type="button" class="button" :disabled="form.processing" @click="dialog?.close()">Cancel</button>
                    <button type="submit" class="button button-primary" :disabled="form.processing">Confirm application</button>
                </footer>
            </form>
        </dialog>
    </Teleport>
</template>

<style scoped src="./application-dialog.css"></style>

<style scoped>
.offer-status-select {
    min-height: 2rem;
    max-width: 100%;
    padding: 0.2rem 0.45rem;
    border: 1px solid #8a9b8e;
    border-radius: 0.4rem;
    background: #fff;
    color: inherit;
    font: inherit;
}

.offer-status-select.is-applied {
    border-color: #9dc9ac;
    background: #edf7ee;
    color: #155739;
}

.status-error {
    margin: 0.25rem 0 0;
    color: #9c2525;
    font-size: 0.8rem;
}
</style>
