<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PasswordRequirements from '@/components/PasswordRequirements.vue';
import { destroy } from '@/routes/profile';
import { update as updatePassword } from '@/routes/user-password';
import { update } from '@/routes/user-profile-information';
import { Form, Head, useForm, usePage } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

defineProps<{
    status?: string;
}>();

const page = usePage();
const user = page.props.auth.user;

function supportedTimezones(): string[] {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch {
        return [user.timezone];
    }
}

const timezone = ref(user.timezone);
const timezones = supportedTimezones();

const newPassword = ref('');

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-brand focus:outline-none focus:ring-1';

const confirmingDeletion = ref(false);
const passwordInput = ref<HTMLInputElement | null>(null);
const deleteForm = useForm({ password: '' });

function confirmDeletion() {
    confirmingDeletion.value = true;
    nextTick(() => passwordInput.value?.focus());
}

function closeDeleteModal() {
    confirmingDeletion.value = false;
    deleteForm.reset();
    deleteForm.clearErrors();
}

function deleteAccount() {
    deleteForm.delete(destroy.url(), {
        preserveScroll: true,
        errorBag: 'deleteAccount',
        onSuccess: () => closeDeleteModal(),
        onError: () => passwordInput.value?.focus(),
    });
}
</script>

<template>
    <Head title="Edit profile" />

    <AppLayout>
        <div class="mx-auto max-w-xl p-4">
            <h1 class="mb-4 text-lg font-medium text-white">Edit profile</h1>

            <div
                v-if="status === 'profile-information-updated'"
                class="mb-4 rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
            >
                Your profile has been updated.
            </div>

            <div
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-6"
            >
                <Form
                    v-bind="update.form()"
                    error-bag="updateProfileInformation"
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
                                autocomplete="given-name"
                                :value="user.first_name"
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
                                :value="user.last_name"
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
                        <label
                            for="display_name"
                            class="mb-1.5 block text-xs text-neutral-400"
                            >Display name</label
                        >
                        <input
                            id="display_name"
                            type="text"
                            name="display_name"
                            autocomplete="nickname"
                            placeholder="Optional"
                            :value="user.display_name ?? ''"
                            :class="inputClasses"
                        />
                        <p
                            v-if="errors.display_name"
                            class="mt-1 text-xs text-red-400"
                        >
                            {{ errors.display_name }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="email"
                            class="mb-1.5 block text-xs text-neutral-400"
                            >Email</label
                        >
                        <input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autocomplete="username"
                            :value="user.email"
                            :class="inputClasses"
                        />
                        <p class="mt-1 text-xs text-neutral-500">
                            Changing your email will require you to verify it
                            again.
                        </p>
                        <p
                            v-if="errors.email"
                            class="mt-1 text-xs text-red-400"
                        >
                            {{ errors.email }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="phone_number"
                            class="mb-1.5 block text-xs text-neutral-400"
                            >Phone number</label
                        >
                        <input
                            id="phone_number"
                            type="tel"
                            name="phone_number"
                            autocomplete="tel"
                            placeholder="Optional"
                            :value="user.phone_number ?? ''"
                            :class="inputClasses"
                        />
                        <p
                            v-if="errors.phone_number"
                            class="mt-1 text-xs text-red-400"
                        >
                            {{ errors.phone_number }}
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
                            <option
                                v-for="tz in timezones"
                                :key="tz"
                                :value="tz"
                            >
                                {{ tz }}
                            </option>
                        </select>
                        <p
                            v-if="errors.timezone"
                            class="mt-1 text-xs text-red-400"
                        >
                            {{ errors.timezone }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="processing"
                        class="self-start rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                    >
                        {{ processing ? 'Saving…' : 'Save changes' }}
                    </button>
                </Form>
            </div>

            <h2 class="mt-8 mb-4 text-lg font-medium text-white">
                Change password
            </h2>

            <div
                v-if="status === 'password-updated'"
                class="mb-4 rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
            >
                Your password has been updated.
            </div>

            <div
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-6"
            >
                <Form
                    v-bind="updatePassword.form()"
                    error-bag="updatePassword"
                    reset-on-success
                    @success="newPassword = ''"
                    #default="{ errors, processing }"
                    class="flex flex-col gap-4"
                >
                    <div>
                        <label
                            for="current_password"
                            class="mb-1.5 block text-xs text-neutral-400"
                            >Current password</label
                        >
                        <input
                            id="current_password"
                            type="password"
                            name="current_password"
                            required
                            autocomplete="current-password"
                            :class="inputClasses"
                        />
                        <p
                            v-if="errors.current_password"
                            class="mt-1 text-xs text-red-400"
                        >
                            {{ errors.current_password }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="new_password"
                            class="mb-1.5 block text-xs text-neutral-400"
                            >New password</label
                        >
                        <input
                            id="new_password"
                            v-model="newPassword"
                            type="password"
                            name="password"
                            required
                            autocomplete="new-password"
                            :class="inputClasses"
                        />
                        <p
                            v-if="errors.password"
                            class="mt-1 text-xs text-red-400"
                        >
                            {{ errors.password }}
                        </p>
                        <PasswordRequirements :password="newPassword" />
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
                        class="self-start rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                    >
                        {{ processing ? 'Saving…' : 'Update password' }}
                    </button>
                </Form>
            </div>

            <div
                class="mt-8 rounded-xl border border-red-900/50 bg-red-950/20 p-6"
            >
                <h2 class="mb-1 text-base font-medium text-red-400">
                    Danger zone
                </h2>
                <p class="mb-4 text-sm text-neutral-400">
                    Deleting your account is permanent and cannot be undone.
                </p>
                <button
                    type="button"
                    class="rounded-md border border-red-800 px-4 py-2 text-sm font-medium text-red-400 transition-colors hover:bg-red-900/30"
                    @click="confirmDeletion"
                >
                    Delete account
                </button>
            </div>
        </div>

        <Teleport to="body">
            <div
                v-if="confirmingDeletion"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="closeDeleteModal"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Delete account
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Once your account is deleted, all of its data will be
                        permanently removed. Enter your password to confirm you
                        want to proceed.
                    </p>

                    <form
                        class="flex flex-col gap-3"
                        @submit.prevent="deleteAccount"
                    >
                        <div>
                            <label
                                for="delete_password"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Password</label
                            >
                            <input
                                id="delete_password"
                                ref="passwordInput"
                                v-model="deleteForm.password"
                                type="password"
                                autocomplete="current-password"
                                :class="inputClasses"
                            />
                            <p
                                v-if="deleteForm.errors.password"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ deleteForm.errors.password }}
                            </p>
                        </div>

                        <div class="mt-2 flex justify-end gap-3">
                            <button
                                type="button"
                                class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                                @click="closeDeleteModal"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="deleteForm.processing"
                                class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-600 disabled:opacity-60"
                            >
                                {{
                                    deleteForm.processing
                                        ? 'Deleting…'
                                        : 'Delete account'
                                }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
