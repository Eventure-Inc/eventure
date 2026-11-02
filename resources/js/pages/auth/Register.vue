<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';
import PasswordRequirements from '@/components/PasswordRequirements.vue';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { store } from '@/routes/register';
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    referral?: {
        kind: 'email_invite' | 'personal_link';
        inviterName: string;
        email?: string;
    } | null;
}>();

const isEmailLocked = computed(() => props.referral?.kind === 'email_invite');
const email = ref(isEmailLocked.value ? (props.referral?.email ?? '') : '');
const password = ref('');

function detectTimezone(): string {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone;
    } catch {
        return 'UTC';
    }
}

function supportedTimezones(): string[] {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch {
        return [detectTimezone()];
    }
}

const timezone = ref(detectTimezone());
const timezones = supportedTimezones();

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-brand focus:outline-none focus:ring-1';

const emailInputClasses = computed(() =>
    cn(
        inputClasses,
        isEmailLocked.value &&
            'cursor-not-allowed border-neutral-800 bg-neutral-900 text-neutral-400 focus:border-neutral-800 focus:ring-0',
    ),
);
</script>

<template>
    <Head title="Create your account" />

    <AuthLayout title="Create your account">
        <div
            v-if="props.referral"
            class="mb-4 rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
        >
            {{ props.referral.inviterName }} invited you to connect on Eventure.
        </div>

        <Form
            v-bind="store.form()"
            #default="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label
                        for="first_name"
                        class="mb-1.5 block text-xs text-neutral-400"
                        >First name</label
                    >
                    <input
                        id="first_name"
                        type="text"
                        name="first_name"
                        required
                        autofocus
                        autocomplete="given-name"
                        :class="inputClasses"
                    />
                    <p
                        v-if="errors.first_name"
                        class="mt-1 text-xs text-red-400"
                    >
                        {{ errors.first_name }}
                    </p>
                </div>

                <div>
                    <label
                        for="last_name"
                        class="mb-1.5 block text-xs text-neutral-400"
                        >Last name</label
                    >
                    <input
                        id="last_name"
                        type="text"
                        name="last_name"
                        required
                        autocomplete="family-name"
                        :class="inputClasses"
                    />
                    <p
                        v-if="errors.last_name"
                        class="mt-1 text-xs text-red-400"
                    >
                        {{ errors.last_name }}
                    </p>
                </div>
            </div>

            <div>
                <label for="email" class="mb-1.5 block text-xs text-neutral-400"
                    >Email</label
                >
                <input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="username"
                    placeholder="name@example.com"
                    v-model="email"
                    :readonly="isEmailLocked"
                    :class="emailInputClasses"
                />
                <p v-if="errors.email" class="mt-1 text-xs text-red-400">
                    {{ errors.email }}
                </p>
            </div>

            <div>
                <label
                    for="timezone"
                    class="mb-1.5 block text-xs text-neutral-400"
                    >Timezone</label
                >
                <select
                    id="timezone"
                    v-model="timezone"
                    name="timezone"
                    :class="inputClasses"
                >
                    <option v-for="tz in timezones" :key="tz" :value="tz">
                        {{ tz }}
                    </option>
                </select>
                <p v-if="errors.timezone" class="mt-1 text-xs text-red-400">
                    {{ errors.timezone }}
                </p>
            </div>

            <div>
                <label
                    for="password"
                    class="mb-1.5 block text-xs text-neutral-400"
                    >Password</label
                >
                <input
                    id="password"
                    v-model="password"
                    type="password"
                    name="password"
                    required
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
                    >Confirm password</label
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
                {{ processing ? 'Creating account…' : 'Create account' }}
            </button>
        </Form>

        <div
            class="mt-4 border-t border-neutral-800 pt-4 text-center text-xs text-neutral-400"
        >
            Already have an account?
            <Link :href="login()" class="text-blue-400 hover:text-blue-300"
                >Sign in</Link
            >
        </div>
    </AuthLayout>
</template>
