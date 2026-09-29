export type ConnectionSource =
    | 'email'
    | 'email_invite'
    | 'personal_link'
    | null;

export type ConnectionPerson = {
    connectionId: number;
    firstName: string;
    lastName: string;
    displayName: string | null;
    status: 'pending' | 'accepted';
    requestedByMe: boolean;
    source: ConnectionSource;
    requestedAt: string;
};

export type PeoplePageProps = {
    incoming: ConnectionPerson[];
    outgoing: ConnectionPerson[];
    connections: ConnectionPerson[];
    counts: {
        connections: number;
        incomingRequests: number;
    };
    inviteLink: string;
    unacceptedInviteCount: number;
    status: string | null;
};

export type EmailInviteSummary = {
    id: number;
    email: string;
    sentAt: string;
    expiresAt: string;
    isExpired: boolean;
};

export type PeopleInvitesPageProps = {
    invites: EmailInviteSummary[];
};
