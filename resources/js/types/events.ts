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
    locationType: EventLocationType;
    placeId: string | null;
    formattedAddress: string | null;
    latitude: number | null;
    longitude: number | null;
    coverUrl: string;
    coverPreset: string | null;
    backgroundUrl: string | null;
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

export type EventLocationType = 'google_place' | 'address' | 'custom';

export type PlannerMessage = {
    role: 'user' | 'assistant';
    content: string;
};

export type PlannerCriteria = {
    event_type: string | null;
    venue_type: string | null;
    area: string | null;
    group_size: number | null;
    budget: 'low' | 'moderate' | 'high' | null;
    setting: 'indoor' | 'outdoor' | null;
    requirements: string[];
};

export type PlannerVenue = {
    placeId: string;
    name: string;
    address: string | null;
    latitude: number | null;
    longitude: number | null;
    rating: number | null;
    ratingCount: number | null;
    category: string | null;
    mapsUrl: string | null;
    photoUrl: string | null;
    photoAttributions: { name: string; uri: string | null }[];
};

export type PlannerReply = {
    reply: string;
    criteria: PlannerCriteria;
    themes: PlannerTheme[];
    searchQuery: string | null;
    venues: PlannerVenue[] | null;
    venueNotice: string | null;
};

export type PlannerTheme = {
    title: string;
    description: string;
    /** A Tabler icon name, without the `ti-` prefix. */
    icon: string;
    /** What the card's illustration shows. */
    imageSubject: string;
};

export type PlannerDetails = {
    title: string;
    description: string;
    coverTheme: string;
    coverPreset: string;
};

export type PlannerCover = {
    name: string;
    url: string;
};

/**
 * What the AI planner hands the create-event form once the host has
 * picked a venue.
 */
export type PlannerResult = {
    venue: PlannerVenue;
    theme: PlannerTheme | null;
    details: PlannerDetails | null;
};
