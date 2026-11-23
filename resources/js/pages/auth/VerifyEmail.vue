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
        <p class="mb-5 text-sm leading-relaxed text-neutral-400">
            Thanks for signing up! Before getting started, click the
            verification link we emailed you. If you didn't get it, we can send
            another.
        </p>

        <div
            v-if="status === 'verification-link-sent'"
            class="mb-5 rounded-xl bg-emerald-400/10 px-3.5 py-2.5 text-sm text-emerald-200 ring-1 ring-emerald-400/20 ring-inset"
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
                class="mt-1 btn w-full btn-primary py-2.5"
            >
                {{ processing ? 'Sending…' : 'Resend verification email' }}
            </button>
        </Form>

        <div
            class="mt-6 border-t border-white/[0.07] pt-5 text-center text-sm text-neutral-400"
        >
            <Link
                :href="logout()"
                method="post"
                class="font-medium text-emerald-300 transition-colors hover:text-emerald-200"
                >Sign out</Link
            >
        </div>
    </AuthLayout>
</template>
