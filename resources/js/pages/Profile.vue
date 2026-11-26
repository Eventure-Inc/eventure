<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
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

const sectionHeadingClasses =
    'mb-4 text-xl font-semibold tracking-tight text-white';
const noticeClasses =
    'mb-4 flex items-center gap-2 rounded-xl bg-emerald-400/10 px-3.5 py-2.5 text-sm text-emerald-200 ring-1 ring-emerald-400/20 ring-inset';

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
        <div class="shell pt-8 pb-16 sm:pt-12">
            <PageHeader
                class="mx-auto max-w-2xl"
                eyebrow="Account"
                title="Profile"
                subtitle="Your details, password and account settings."
            />

            <div class="mx-auto mt-8 max-w-2xl space-y-10 sm:mt-10">
                <section aria-labelledby="details-heading">
                    <h2 id="details-heading" :class="sectionHeadingClasses">
                        Your details
                    </h2>

                    <div
                        v-if="status === 'profile-information-updated'"
                        role="status"
                        :class="noticeClasses"
                    >
                        <i
                            class="ti ti-circle-check text-base"
                            aria-hidden="true"
                        />
                        Your profile has been updated.
                    </div>

                    <div class="animate-rise surface p-6 sm:p-8">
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
                                        :value="user.last_name"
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
                                    class="field"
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
                                    class="field"
                                />
                                <p class="mt-1 text-xs text-neutral-500">
                                    Changing your email will require you to
                                    verify it again.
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
                                    class="field"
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
                                    class="field"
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
                                class="mt-1 btn self-start btn-primary px-5 py-2.5"
                            >
                                {{ processing ? 'Saving…' : 'Save changes' }}
                            </button>
                        </Form>
                    </div>
                </section>

                <section aria-labelledby="password-heading">
                    <h2 id="password-heading" :class="sectionHeadingClasses">
                        Change password
                    </h2>

                    <div
                        v-if="status === 'password-updated'"
                        role="status"
                        :class="noticeClasses"
                    >
                        <i
                            class="ti ti-circle-check text-base"
                            aria-hidden="true"
                        />
                        Your password has been updated.
                    </div>

                    <div
                        class="animate-rise surface p-6 [animation-delay:60ms] sm:p-8"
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
                                    class="field"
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
                                    class="field"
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
                                class="mt-1 btn self-start btn-primary px-5 py-2.5"
                            >
                                {{ processing ? 'Saving…' : 'Update password' }}
                            </button>
                        </Form>
                    </div>
                </section>

                <section aria-labelledby="danger-heading">
                    <h2 id="danger-heading" :class="sectionHeadingClasses">
                        Danger zone
                    </h2>
                    <div
                        class="flex animate-rise flex-col gap-4 rounded-2xl bg-red-950/25 p-6 ring-1 ring-red-500/20 [animation-delay:120ms] ring-inset sm:flex-row sm:items-center sm:justify-between sm:p-8"
                    >
                        <div>
                            <p class="text-sm font-medium text-white">
                                Delete your account
                            </p>
                            <p class="mt-1 text-sm text-neutral-400">
                                This is permanent and cannot be undone.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="btn shrink-0 btn-danger"
                            @click="confirmDeletion"
                        >
                            <i class="ti ti-trash" aria-hidden="true" />
                            Delete account
                        </button>
                    </div>
                </section>
            </div>
        </div>

        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                leave-active-class="transition duration-150 ease-in"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="confirmingDeletion"
                    class="fixed inset-0 z-30 flex items-end justify-center bg-black/70 p-3 backdrop-blur-sm sm:items-center sm:p-4"
                    @click.self="closeDeleteModal"
                    @keydown.esc="closeDeleteModal"
                >
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="delete-account-heading"
                        class="w-full max-w-md animate-rise rounded-3xl bg-graphite-900 p-6 shadow-2xl ring-1 shadow-black/60 ring-white/10"
                    >
                        <div class="flex items-start gap-4">
                            <span
                                class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-red-500/15 text-red-300 ring-1 ring-red-400/25"
                                aria-hidden="true"
                            >
                                <i class="ti ti-alert-triangle text-xl" />
                            </span>
                            <div class="min-w-0">
                                <h2
                                    id="delete-account-heading"
                                    class="text-lg font-semibold text-white"
                                >
                                    Delete your account?
                                </h2>
                                <p class="mt-1.5 text-sm text-neutral-400">
                                    All of your data will be permanently
                                    removed. Enter your password to confirm.
                                </p>
                            </div>
                        </div>

                        <form class="mt-5" @submit.prevent="deleteAccount">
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
                                class="field"
                            />
                            <p
                                v-if="deleteForm.errors.password"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ deleteForm.errors.password }}
                            </p>

                            <div
                                class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                            >
                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    @click="closeDeleteModal"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="deleteForm.processing"
                                    class="btn btn-danger"
                                >
                                    <i
                                        v-if="deleteForm.processing"
                                        class="ti ti-loader-2 animate-spin"
                                        aria-hidden="true"
                                    />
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
            </Transition>
        </Teleport>
    </AppLayout>
</template>
