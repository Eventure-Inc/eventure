<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';
import { login } from '@/routes';
import { email } from '@/routes/password';
import { Form, Head, Link } from '@inertiajs/vue3';

defineProps<{
    status?: string;
}>();

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-brand focus:outline-none focus:ring-1';
</script>

<template>
    <Head title="Forgot password" />

    <AuthLayout title="Reset your password">
        <p class="mb-4 text-sm text-neutral-400">
            Enter your email address and we'll send you a link to reset your
            password.
        </p>

        <div
            v-if="status"
            class="mb-4 rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
        >
            {{ status }}
        </div>

        <Form
            v-bind="email.form()"
            #default="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <div>
                <label for="email" class="mb-1.5 block text-xs text-neutral-400"
                    >Email</label
                >
                <input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="name@example.com"
                    :class="inputClasses"
                />
                <p v-if="errors.email" class="mt-1 text-xs text-red-400">
                    {{ errors.email }}
                </p>
            </div>

            <button
                type="submit"
                :disabled="processing"
                class="rounded-md bg-brand py-2.5 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
            >
                {{ processing ? 'Sending…' : 'Email password reset link' }}
            </button>
        </Form>

        <div
            class="mt-4 border-t border-neutral-800 pt-4 text-center text-xs text-neutral-400"
        >
            Remembered your password?
            <Link :href="login()" class="text-blue-400 hover:text-blue-300"
                >Sign in</Link
            >
        </div>
    </AuthLayout>
</template>
