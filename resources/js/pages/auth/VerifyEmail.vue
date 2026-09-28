<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';
import { logout } from '@/routes';
import { send } from '@/routes/verification';
import { Form, Head, Link } from '@inertiajs/vue3';

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Verify email" />

    <AuthLayout title="Verify your email">
        <p class="mb-4 text-sm text-neutral-400">
            Thanks for signing up! Before getting started, click the
            verification link we emailed you. If you didn't get it, we can send
            another.
        </p>

        <div
            v-if="status === 'verification-link-sent'"
            class="mb-4 rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
        >
            A new verification link has been sent to the email address you
            provided.
        </div>

        <Form
            v-bind="send.form()"
            #default="{ processing }"
            class="flex flex-col gap-3"
        >
            <button
                type="submit"
                :disabled="processing"
                class="rounded-md bg-brand py-2.5 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
            >
                {{ processing ? 'Sending…' : 'Resend verification email' }}
            </button>
        </Form>

        <div
            class="mt-4 border-t border-neutral-800 pt-4 text-center text-xs text-neutral-400"
        >
            <Link
                :href="logout()"
                method="post"
                class="text-blue-400 hover:text-blue-300"
                >Sign out</Link
            >
        </div>
    </AuthLayout>
</template>
