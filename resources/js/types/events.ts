export type InviteableConnection = {
    id: number;
    firstName: string;
    lastName: string;
    displayName: string | null;
};

export type EventCoverPreset = {
    key: string;
    label: string;
    url: string;
};

export type HomePageProps = {
    inviteableConnections: InviteableConnection[];
    coverPresets: EventCoverPreset[];
    status: string | null;
    upcomingEvents: EventCardData[];
    awaitingReply: EventCardData[];
    pastEvents?: PaginatedEvents;
    cancelledEvents?: PaginatedEvents;
};

export type EventCardData = {
    id: number;
    name: string;
    location: string;
    coverUrl: string;
    startsAt: string;
    hostName: string;
    goingCount: number;
    capacity: number | null;
    role: 'hosting' | 'going' | 'waitlisted' | 'invited';
    waitlistPosition: number | null;
    cancelledAt: string | null;
};

export type PaginatedEvents = {
    data: EventCardData[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type EventDetail = {
    id: number;
    name: string;
    description: string | null;
    location: string;
    placeId: string | null;
    formattedAddress: string | null;
    coverUrl: string;
    coverPreset: string | null;
    startsAt: string;
    endsAt: string;
    capacity: number | null;
    reminderOffset: number;
    goingCount: number;
    cancelledAt: string | null;
    isHost: boolean;
    hostId: number;
    hostName: string;
    canChat: boolean;
    canManage: boolean;
};

export type EventInvitationStatus =
    | 'invited'
    | 'going'
    | 'declined'
    | 'waitlisted'
    | 'cancelled';

export type EventDetailInvitation = {
    status: EventInvitationStatus;
    position: number | null;
    respondedAt: string | null;
    canRespond: boolean;
    canWithdraw: boolean;
};

export type EventAttendee = {
    id: number;
    firstName: string;
    lastName: string;
};

export type EventInviteeRow = {
    userId: number;
    firstName: string;
    lastName: string;
    status: EventInvitationStatus;
    position: number | null;
};

export type EventMessage = {
    id: number;
    type: 'user' | 'system';
    body: string;
    createdAt: string;
    userId: number | null;
    userName: string | null;
};

export type EventShowPageProps = {
    event: EventDetail;
    coverPresets: EventCoverPreset[];
    invitation: EventDetailInvitation | null;
    attendees: EventAttendee[];
    everyoneGoing?: EventAttendee[];
    messages: EventMessage[];
    invitees?: EventInviteeRow[];
    inviteableConnections?: InviteableConnection[];
};

export type CalendarEventRole = 'hosting' | 'going' | 'waitlisted' | 'invited';

export type CalendarEvent = {
    id: string;
    title: string;
    start: string;
    end: string;
    className: string;
    extendedProps: {
        eventId: number;
        location: string;
        hostName: string;
        role: CalendarEventRole;
        waitlistPosition: number | null;
        goingCount: number;
        capacity: number | null;
    };
};
