<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

defineProps<{
    appName: string;
}>();
</script>

<template>
    <Head :title="`Sign in · ${appName}`" />

    <main class="sign-in">
        <section class="sign-in-panel" aria-labelledby="sign-in-title">
            <header>
                <p>{{ appName }}</p>
                <h1 id="sign-in-title">Sign in</h1>
            </header>

            <Form action="/login" method="post" :reset-on-error="['password']" v-slot="{ errors, processing }">
                <div class="sign-in-field">
                    <label for="email">Email address</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        autocomplete="username"
                        :aria-invalid="Boolean(errors.email)"
                        :aria-describedby="errors.email ? 'email-error' : undefined"
                        required
                    >
                    <p v-if="errors.email" id="email-error" class="sign-in-error" role="alert">{{ errors.email }}</p>
                </div>

                <div class="sign-in-field">
                    <label for="password">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        :aria-invalid="Boolean(errors.password)"
                        :aria-describedby="errors.password ? 'password-error' : undefined"
                        required
                    >
                    <p v-if="errors.password" id="password-error" class="sign-in-error" role="alert">{{ errors.password }}</p>
                </div>

                <button class="button button-primary" type="submit" :disabled="processing">
                    {{ processing ? 'Signing in…' : 'Sign in' }}
                </button>
            </Form>
        </section>
    </main>
</template>
