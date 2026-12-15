<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{
    appName: string;
}>();
</script>

<template>
    <Head :title="appName" />

    <main class="home">
        <h1>{{ appName }}</h1>
        <p>Find job offers, prepare cover letters, and track your applications.</p>
    </main>
</template>
