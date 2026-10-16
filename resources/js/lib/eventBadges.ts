import type { EventInvitationStatus } from '@/types';

export const eventBadges: Record<
    EventInvitationStatus | 'hosting',
    { label: string; classes: string }
> = {
    hosting: { label: 'Hosting', classes: 'bg-blue-950 text-blue-300' },
    going: { label: 'Going', classes: 'bg-emerald-950 text-emerald-400' },
    waitlisted: { label: 'Waitlist', classes: 'bg-amber-950 text-amber-400' },
    invited: { label: 'Invited', classes: 'bg-neutral-800 text-neutral-400' },
    declined: { label: 'Declined', classes: 'bg-neutral-800 text-neutral-500' },
    cancelled: {
        label: 'Cancelled',
        classes: 'bg-neutral-800 text-neutral-500',
    },
};
