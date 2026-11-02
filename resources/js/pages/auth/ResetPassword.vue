<script setup lang="ts">
import PasswordRequirements from '@/components/PasswordRequirements.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { update } from '@/routes/password';
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    token: string;
    email: string;
}>();

const password = ref('');

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-brand focus:outline-none focus:ring-1';
</script>

<template>
    <Head title="Reset password" />

    <AuthLayout title="Choose a new password">
        <Form
            v-bind="update.form()"
            #default="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <input type="hidden" name="token" :value="props.token" />

            <div>
                <label for="email" class="mb-1.5 block text-xs text-neutral-400"
                    >Email</label
                >
                <input
                    id="email"
                    type="email"
                    name="email"
                    required
                    readonly
                    autocomplete="username"
                    :value="props.email"
                    class="w-full cursor-not-allowed rounded-md border border-neutral-700 bg-neutral-900 px-3 py-2 text-sm text-neutral-400"
                />
                <p v-if="errors.email" class="mt-1 text-xs text-red-400">
                    {{ errors.email }}
                </p>
            </div>

            <div>
                <label
                    for="password"
                    class="mb-1.5 block text-xs text-neutral-400"
                    >New password</label
                >
                <input
                    id="password"
                    v-model="password"
                    type="password"
                    name="password"
                    required
                    autofocus
                    autocomplete="new-password"
                    placeholder="••••••••"
                    :class="inputClasses"
                />
                <p v-if="errors.password" class="mt-1 text-xs text-red-400">
                    {{ errors.password }}
                </p>
                <PasswordRequirements :password="password" />
            </div>

            <div>
                <label
                    for="password_confirmation"
                    class="mb-1.5 block text-xs text-neutral-400"
                    >Confirm new password</label
                >
                <input
                    id="password_confirmation"
                    type="password"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="••••••••"
                    :class="inputClasses"
                />
                <p
                    v-if="errors.password_confirmation"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ errors.password_confirmation }}
                </p>
            </div>

            <button
                type="submit"
                :disabled="processing"
                class="rounded-md bg-brand py-2.5 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
            >
                {{ processing ? 'Resetting…' : 'Reset password' }}
            </button>
        </Form>
    </AuthLayout>
</template>
