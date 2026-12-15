<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

defineProps<{
    appName: string;
}>();
</script>

<template>
    <Head :title="appName" />

    <main class="home">
        <Form action="/logout" method="post" class="home-session" v-slot="{ processing }">
            <button class="button" type="submit" :disabled="processing">Sign out</button>
        </Form>
        <h1>{{ appName }}</h1>
        <p>Find job offers, prepare cover letters, and track your applications.</p>
    </main>
</template>
