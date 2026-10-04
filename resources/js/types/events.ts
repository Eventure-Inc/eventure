export type InviteableConnection = {
    id: number;
    firstName: string;
    lastName: string;
    displayName: string | null;
};

export type HomePageProps = {
    inviteableConnections: InviteableConnection[];
    status: string | null;
    upcomingEvents: EventCardData[];
    awaitingReply: EventCardData[];
};

export type EventCardData = {
    id: number;
    name: string;
    location: string;
    startsAt: string;
    hostName: string;
    goingCount: number;
    capacity: number | null;
    role: 'hosting' | 'going' | 'waitlisted';
    waitlistPosition: number | null;
};
