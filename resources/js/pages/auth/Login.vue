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
</script>

<template>
    <Head title="Sign in" />

    <AuthLayout title="Sign in">
        <div
            v-if="status"
            class="mb-5 rounded-xl bg-emerald-400/10 px-3.5 py-2.5 text-sm text-emerald-200 ring-1 ring-emerald-400/20 ring-inset"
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
                    class="field"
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
                        class="text-xs font-medium text-emerald-300 transition-colors hover:text-emerald-200"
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
                    class="field"
                />
                <p v-if="errors.password" class="mt-1 text-xs text-red-400">
                    {{ errors.password }}
                </p>
            </div>

            <label class="flex items-center gap-2.5 text-sm text-neutral-300">
                <input
                    type="checkbox"
                    name="remember"
                    class="size-4 rounded accent-emerald-400"
                />
                Keep me signed in
            </label>

            <button
                type="submit"
                :disabled="processing"
                class="mt-1 btn w-full btn-primary py-2.5"
            >
                {{ processing ? 'Signing in…' : 'Sign in' }}
            </button>
        </Form>

        <div
            class="mt-6 border-t border-white/[0.07] pt-5 text-center text-sm text-neutral-400"
        >
            New here?
            <Link
                :href="register()"
                class="font-medium text-emerald-300 transition-colors hover:text-emerald-200"
                >Create an account</Link
            >
        </div>
    </AuthLayout>
</template>
