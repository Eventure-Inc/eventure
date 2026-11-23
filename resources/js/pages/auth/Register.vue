<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';
import PasswordRequirements from '@/components/PasswordRequirements.vue';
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
</script>

<template>
    <Head title="Create your account" />

    <AuthLayout title="Create your account">
        <div
            v-if="props.referral"
            class="mb-5 rounded-xl bg-emerald-400/10 px-3.5 py-2.5 text-sm text-emerald-200 ring-1 ring-emerald-400/20 ring-inset"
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
                        class="field"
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
                        class="field"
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
                    class="field"
                    :class="{
                        'cursor-not-allowed text-neutral-400': isEmailLocked,
                    }"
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
                    class="field"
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
                    class="field"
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
                    class="field"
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
                class="mt-1 btn w-full btn-primary py-2.5"
            >
                {{ processing ? 'Creating account…' : 'Create account' }}
            </button>
        </Form>

        <div
            class="mt-6 border-t border-white/[0.07] pt-5 text-center text-sm text-neutral-400"
        >
            Already have an account?
            <Link
                :href="login()"
                class="font-medium text-emerald-300 transition-colors hover:text-emerald-200"
                >Sign in</Link
            >
        </div>
    </AuthLayout>
</template>
