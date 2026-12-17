<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, useTemplateRef } from 'vue';
import { webLink, type Offer } from './offer';

const props = defineProps<{
    offer: Pick<Offer, 'id' | 'title' | 'sentAt' | 'application' | 'url'>;
}>();

const dialog = useTemplateRef<HTMLDialogElement>('applicationDialog');
const form = useForm({ sent: true, proposed_rate: '', notes: '' });
const applicationUrl = computed(() => webLink(props.offer.application?.url));
const listingUrl = computed(() => webLink(props.offer.url));

function open() {
    form.resetAndClearErrors();
    dialog.value?.showModal();
}

function recordApplication(sent: boolean) {
    form.sent = sent;
    form.patch(`/offers/${props.offer.id}/application`, {
        errorBag: `application-${props.offer.id}`,
        preserveScroll: true,
        onSuccess: () => dialog.value?.close(),
    });
}
</script>

<template>
    <button v-if="offer.sentAt" type="button" class="button" :disabled="form.processing" @click="recordApplication(false)">
        Undo sent
    </button>
    <button v-else type="button" class="button" aria-haspopup="dialog" :disabled="form.processing" @click="open">
        Apply
    </button>

    <Teleport to="body">
        <dialog
            ref="applicationDialog" class="panel-card application-dialog"
            :aria-labelledby="`application-title-${offer.id}`" :aria-describedby="`application-description-${offer.id}`"
            @cancel="form.processing && $event.preventDefault()"
        >
            <form @submit.prevent="recordApplication(true)">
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
                    <button type="submit" class="button button-primary" :disabled="form.processing">Confirm sent</button>
                </footer>
            </form>
        </dialog>
    </Teleport>
</template>

<style scoped src="./application-dialog.css"></style>
