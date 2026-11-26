import type { EventInvitationStatus } from '@/types';

export const eventBadges: Record<
    EventInvitationStatus | 'hosting',
    { label: string; icon: string; classes: string }
> = {
    hosting: {
        label: 'Hosting',
        icon: 'crown',
        classes: 'bg-sky-400/15 text-sky-200 ring-1 ring-sky-300/30',
    },
    going: {
        label: 'Going',
        icon: 'circle-check',
        classes:
            'bg-emerald-400/15 text-emerald-200 ring-1 ring-emerald-300/30',
    },
    waitlisted: {
        label: 'Waitlist',
        icon: 'hourglass',
        classes: 'bg-amber-400/15 text-amber-200 ring-1 ring-amber-300/30',
    },
    invited: {
        label: 'Invited',
        icon: 'mail',
        classes: 'bg-white/10 text-neutral-200 ring-1 ring-white/15',
    },
    declined: {
        label: 'Declined',
        icon: 'circle-x',
        classes: 'bg-white/5 text-neutral-400 ring-1 ring-white/10',
    },
    cancelled: {
        label: 'Cancelled',
        icon: 'ban',
        classes: 'bg-white/5 text-neutral-400 ring-1 ring-white/10',
    },
};
