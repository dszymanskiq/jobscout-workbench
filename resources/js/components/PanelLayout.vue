<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';

defineProps<{
    active: 'home' | 'offers' | 'job-types' | 'job-sources' | 'settings';
}>();
</script>

<template>
    <header class="panel-header">
        <div class="panel-header-inner">
            <Link href="/" class="panel-brand">JobScout Workbench</Link>
            <nav class="panel-nav" aria-label="Main">
                <Link href="/" :aria-current="active === 'home' ? 'page' : undefined">Dashboard</Link>
                <Link href="/offers" :aria-current="active === 'offers' ? 'page' : undefined">Offers</Link>
                <Link href="/job-types" :aria-current="active === 'job-types' ? 'page' : undefined">Job types</Link>
                <Link href="/job-sources" :aria-current="active === 'job-sources' ? 'page' : undefined">Job sources</Link>
                <Link href="/settings" :aria-current="active === 'settings' ? 'page' : undefined">Settings</Link>
            </nav>
            <Form action="/logout" method="post" v-slot="{ processing }">
                <button class="button" type="submit" :disabled="processing">Sign out</button>
            </Form>
        </div>
    </header>
    <slot />
</template>

<style scoped>
.panel-header {
    border-bottom: 1px solid #d5dfd5;
    background: #fff;
}

.panel-header-inner {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem 1.5rem;
    max-width: 76rem;
    margin: 0 auto;
    padding: 0.8rem clamp(1rem, 4vw, 2.5rem);
    box-sizing: border-box;
}

.panel-brand {
    color: #17241d;
    font-weight: 700;
    text-decoration: none;
}

.panel-nav {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.3rem;
    margin-right: auto;
}

.panel-nav a {
    padding: 0.5rem 0.7rem;
    border-radius: 0.35rem;
    color: #45554a;
    font-size: 0.9rem;
    text-decoration: none;
}

.panel-nav a[aria-current='page'] {
    color: #234b36;
    background: #edf2eb;
    font-weight: 600;
}

@media (max-width: 34rem) {
    .panel-nav {
        order: 1;
        width: 100%;
    }

    form {
        margin-left: auto;
    }
}
</style>
