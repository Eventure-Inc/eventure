<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request as forgotPassword } from '@/routes/password';
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{
    canResetPassword: boolean;
    status?: string;
}>();

/**
 * An error the page arrived with, not one from submitting this form:
 * e.g. being signed out because an admin locked the account.
 */
const page = usePage();
const arrivedWithEmailError = computed(() => page.props.errors.email);

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-brand focus:outline-none focus:ring-1';
</script>

<template>
    <Head title="Sign in" />

    <AuthLayout title="Sign in">
        <div
            v-if="status"
            class="mb-4 rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
        >
            {{ status }}
        </div>

        <Form
            v-bind="store.form()"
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
                <p
                    v-if="errors.email || arrivedWithEmailError"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ errors.email || arrivedWithEmailError }}
                </p>
            </div>

            <div>
                <div class="mb-1.5 flex items-baseline justify-between">
                    <label for="password" class="text-xs text-neutral-400"
                        >Password</label
                    >
                    <Link
                        v-if="canResetPassword"
                        :href="forgotPassword()"
                        class="text-xs text-blue-400 hover:text-blue-300"
                    >
                        Forgot password?
                    </Link>
                </div>
                <input
                    id="password"
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="••••••••"
                    :class="inputClasses"
                />
                <p v-if="errors.password" class="mt-1 text-xs text-red-400">
                    {{ errors.password }}
                </p>
            </div>

            <label class="flex items-center gap-2 text-xs text-neutral-400">
                <input
                    type="checkbox"
                    name="remember"
                    class="rounded border-neutral-700 bg-neutral-950 text-brand focus:ring-brand"
                />
                Keep me signed in
            </label>

            <button
                type="submit"
                :disabled="processing"
                class="rounded-md bg-brand py-2.5 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
            >
                {{ processing ? 'Signing in…' : 'Sign in' }}
            </button>
        </Form>

        <div
            class="mt-4 border-t border-neutral-800 pt-4 text-center text-xs text-neutral-400"
        >
            New here?
            <Link :href="register()" class="text-blue-400 hover:text-blue-300"
                >Create an account</Link
            >
        </div>
    </AuthLayout>
</template>
