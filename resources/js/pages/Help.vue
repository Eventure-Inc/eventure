<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * About Eventure and answers to common questions. Public, so visitors can
 * read it before signing up; members see it inside the app's frame.
 *
 * Keep the answers in step with the app's real rules (see CLAUDE.md's
 * Decisions and the policies in app/Policies) when those change.
 */
const page = usePage();
const layout = computed(() =>
    page.props.auth.user ? AppLayout : PublicLayout,
);

const principles = [
    {
        icon: 'lock',
        title: 'Private by design',
        text: 'Every event is invitation-only. There is no public feed, no discovery, and no content from strangers.',
    },
    {
        icon: 'users',
        title: 'Built on real connections',
        text: 'You connect with people you already know, and only your connections can invite you to events.',
    },
    {
        icon: 'calendar-check',
        title: 'Everything in one place',
        text: 'Invitations, RSVPs, waitlists, chat and reminders live with the event, so nobody has to chase replies.',
    },
];

type Topic = {
    id: string;
    icon: string;
    title: string;
    questions: { question: string; answer: string }[];
};

const topics: Topic[] = [
    {
        id: 'getting-started',
        icon: 'rocket',
        title: 'Getting started',
        questions: [
            {
                question: 'How do I create an account?',
                answer: "Choose Create account and enter your name, email, timezone and a password. We'll email you a link to confirm your address before you can start. If you're signing up from an invitation that was emailed to you, your address is already confirmed.",
            },
            {
                question: 'What does my password need?',
                answer: 'At least 12 characters, with upper- and lowercase letters, a number and a symbol. A checklist under the password field shows which rules you have met as you type.',
            },
            {
                question: 'What should I do first?',
                answer: "Add the people you plan with on the People page. Once they've accepted, you can invite them to events and they can invite you.",
            },
        ],
    },
    {
        id: 'connections',
        icon: 'user-plus',
        title: 'Connections',
        questions: [
            {
                question: 'What is a connection?',
                answer: "Someone you've agreed to plan events with. You need to be connected with someone before either of you can invite the other to an event.",
            },
            {
                question: 'How do I add someone?',
                answer: "Enter their email on the People page. If they already have an account, they get a connection request to accept or decline. If they don't, we email them a link to sign up, and your request is waiting for them when they arrive.",
            },
            {
                question: 'How long does an emailed invitation last?',
                answer: 'Seven days. After that the link stops working, and you can send a new one from the People page.',
            },
            {
                question: 'What is my personal invite link?',
                answer: 'A link on the People page that you can share anywhere, such as a group chat. Anyone who opens it can sign up, or, if they already have an account, send you a connection request.',
            },
            {
                question: 'What happens if I remove a connection?',
                answer: "Neither of you can invite the other to new events. Any RSVPs you already have for each other's events stay as they are.",
            },
        ],
    },
    {
        id: 'events',
        icon: 'calendar-event',
        title: 'Events and invitations',
        questions: [
            {
                question: 'How do I create an event?',
                answer: 'Use Create event on any page. You can talk it through with the AI planner, when it is available, or fill in the details yourself: a name, description, date and time, location, an optional guest limit, a reminder, and the connections you want to invite.',
            },
            {
                question: 'Who can see my event?',
                answer: 'Only you and the people you invite. Events never appear anywhere public.',
            },
            {
                question: 'Can I keep my address private?',
                answer: 'Yes. Choose Custom place name for the location and enter something like "Tyler\'s House". Guests see exactly that name, with no address, map or directions.',
            },
            {
                question: 'How do I reply to an invitation?',
                answer: "Open the event, or find it on Home, and choose Going or Can't go. You can reply any time until the event ends.",
            },
            {
                question: "What if I can't go after saying yes?",
                answer: "Open the event and choose Leave event. If there's a waitlist, your spot goes to the next person in line.",
            },
            {
                question: 'Can the host change or cancel an event?',
                answer: "Yes, until the event ends. Everyone going or waitlisted is notified of changes a few minutes after the host finishes editing. If an event is cancelled, everyone invited, going or waitlisted is told it's off.",
            },
            {
                question: 'Can the host invite more people later?',
                answer: 'Yes. From Manage invitations, the host can invite more connections, take back an invitation nobody has answered yet, or remove someone who is going.',
            },
        ],
    },
    {
        id: 'waitlist',
        icon: 'hourglass',
        title: 'Guest limits and the waitlist',
        questions: [
            {
                question: 'What happens when an event is full?',
                answer: 'Anyone who says Going after the limit is reached joins the waitlist, in the order they replied. When a spot opens, the first person in line moves up automatically and gets an email.',
            },
            {
                question: 'Can a host invite more people than the limit?',
                answer: 'Yes. The limit only caps how many people can be going at once, not how many are invited.',
            },
            {
                question: 'What if the host lowers the limit?',
                answer: 'The people who most recently said Going move to the waitlist, and get an email, until the event is back within its limit.',
            },
        ],
    },
    {
        id: 'chat',
        icon: 'messages',
        title: 'Event chat',
        questions: [
            {
                question: 'Who can use the chat?',
                answer: "The host and everyone invited, from the moment they're invited. People who decline or leave the event can no longer post.",
            },
            {
                question: 'What happens to the chat after the event?',
                answer: 'It becomes read-only once the event ends or is cancelled, so you can still look back at what was said.',
            },
        ],
    },
    {
        id: 'notifications',
        icon: 'bell',
        title: 'Notifications and reminders',
        questions: [
            {
                question: 'What shows up in the bell?',
                answer: "Connection requests, invitations waiting for your reply, unread chats and event updates. If you dismiss something that still needs a reply, it moves to your Notification log so it isn't lost.",
            },
            {
                question: 'What do I get by email?',
                answer: 'Important changes: an event you are going to being updated or cancelled, moving up from a waitlist, being removed from an event, and reminders.',
            },
            {
                question: 'How do reminders work?',
                answer: 'The host picks when to remind everyone: 15 minutes, 1 hour, 1 day or 1 week before the event. Everyone going gets the reminder by email.',
            },
        ],
    },
    {
        id: 'calendar',
        icon: 'calendar',
        title: 'Calendar',
        questions: [
            {
                question: 'What does the Calendar show?',
                answer: "A month view of the events you're hosting or invited to. Invitations you haven't answered yet are shown dimmed.",
            },
            {
                question:
                    'Can I see my events in Google, Outlook or Apple Calendar?',
                answer: 'Yes. On the Calendar page, choose to subscribe in another calendar and copy your link into that app. It updates as your RSVPs change, though most apps only check every 12 to 24 hours. Keep the link to yourself: anyone who has it can see your schedule.',
            },
        ],
    },
    {
        id: 'account',
        icon: 'user-circle',
        title: 'Your account',
        questions: [
            {
                question: 'How do I change my details or password?',
                answer: 'Open Profile from the menu under your avatar. You can change your name, display name, email, phone number, timezone and password there. Changing your email means confirming the new address.',
            },
            {
                question: 'Why do event times look different to a friend?',
                answer: 'Times are shown in your own timezone. Check that the timezone on your Profile is where you are.',
            },
            {
                question: 'How do I delete my account?',
                answer: 'Go to Profile and use Delete account in the Danger zone. This is permanent and removes your data.',
            },
        ],
    },
];
</script>

<template>
    <Head title="Help" />

    <component :is="layout">
        <div class="shell pt-8 pb-16 sm:pt-12">
            <div class="mx-auto max-w-3xl">
                <PageHeader
                    eyebrow="Help"
                    title="About Eventure"
                    subtitle="A private event planner for the people in your life: family, friends and coworkers."
                />

                <section
                    aria-label="What makes Eventure different"
                    class="mt-8 grid animate-rise gap-3 sm:mt-10 sm:grid-cols-3"
                >
                    <div
                        v-for="principle in principles"
                        :key="principle.title"
                        class="surface p-5"
                    >
                        <span
                            class="flex size-10 items-center justify-center rounded-xl bg-emerald-400/10 text-emerald-300 ring-1 ring-emerald-300/20"
                            aria-hidden="true"
                        >
                            <i
                                :class="['ti text-xl', `ti-${principle.icon}`]"
                            />
                        </span>
                        <h2 class="mt-4 font-semibold text-white">
                            {{ principle.title }}
                        </h2>
                        <p
                            class="mt-1.5 text-sm leading-relaxed text-neutral-400"
                        >
                            {{ principle.text }}
                        </p>
                    </div>
                </section>

                <nav
                    aria-label="Help topics"
                    class="mt-10 flex flex-wrap gap-2"
                >
                    <a
                        v-for="topic in topics"
                        :key="topic.id"
                        :href="`#${topic.id}`"
                        class="inline-flex items-center gap-1.5 rounded-full bg-white/[0.04] px-3.5 py-1.5 text-sm text-neutral-300 ring-1 ring-white/10 transition-colors hover:bg-white/[0.08] hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-300"
                    >
                        <i
                            :class="['ti text-emerald-300', `ti-${topic.icon}`]"
                            aria-hidden="true"
                        />
                        {{ topic.title }}
                    </a>
                </nav>

                <div class="mt-10 space-y-10">
                    <section
                        v-for="topic in topics"
                        :id="topic.id"
                        :key="topic.id"
                        :aria-labelledby="`${topic.id}-heading`"
                        class="scroll-mt-24"
                    >
                        <h2
                            :id="`${topic.id}-heading`"
                            class="mb-3 flex items-center gap-2 text-xl font-semibold tracking-tight text-white"
                        >
                            <i
                                :class="[
                                    'ti text-emerald-300',
                                    `ti-${topic.icon}`,
                                ]"
                                aria-hidden="true"
                            />
                            {{ topic.title }}
                        </h2>
                        <div
                            class="divide-y divide-white/[0.06] surface px-1.5"
                        >
                            <details
                                v-for="item in topic.questions"
                                :key="item.question"
                                class="group/faq"
                            >
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-xl px-4 py-3.5 text-sm font-medium text-neutral-100 transition-colors hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-300 [&::-webkit-details-marker]:hidden"
                                >
                                    {{ item.question }}
                                    <i
                                        class="ti ti-chevron-down shrink-0 text-neutral-500 transition-transform group-open/faq:rotate-180"
                                        aria-hidden="true"
                                    />
                                </summary>
                                <p
                                    class="px-4 pb-4 text-sm leading-relaxed text-neutral-400"
                                >
                                    {{ item.answer }}
                                </p>
                            </details>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </component>
</template>
