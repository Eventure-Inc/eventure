export type InviteableConnection = {
    id: number;
    firstName: string;
    lastName: string;
    displayName: string | null;
};

export type HomePageProps = {
    inviteableConnections: InviteableConnection[];
    status: string | null;
};
