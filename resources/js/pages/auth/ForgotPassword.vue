<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';
import { login } from '@/routes';
import { email } from '@/routes/password';
import { Form, Head, Link } from '@inertiajs/vue3';

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Forgot password" />

    <AuthLayout title="Reset your password">
        <p class="mb-5 text-sm leading-relaxed text-neutral-400">
            Enter your email address and we'll send you a link to reset your
            password.
        </p>

        <div
            v-if="status"
            class="mb-5 rounded-xl bg-emerald-400/10 px-3.5 py-2.5 text-sm text-emerald-200 ring-1 ring-emerald-400/20 ring-inset"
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
                    class="field"
                />
                <p v-if="errors.email" class="mt-1 text-xs text-red-400">
                    {{ errors.email }}
                </p>
            </div>

            <button
                type="submit"
                :disabled="processing"
                class="mt-1 btn w-full btn-primary py-2.5"
            >
                {{ processing ? 'Sending…' : 'Email password reset link' }}
            </button>
        </Form>

        <div
            class="mt-6 border-t border-white/[0.07] pt-5 text-center text-sm text-neutral-400"
        >
            Remembered your password?
            <Link
                :href="login()"
                class="font-medium text-emerald-300 transition-colors hover:text-emerald-200"
                >Sign in</Link
            >
        </div>
    </AuthLayout>
</template>
