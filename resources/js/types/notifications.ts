export type ConnectionRequestNotification = {
    id: number;
    name: string;
};

export type AwaitingReplyNotification = {
    id: number;
    name: string;
};

export type UnreadChatNotification = {
    id: number;
    name: string;
};

export type NotificationDropdown = {
    connectionRequests: ConnectionRequestNotification[];
    awaitingReply: AwaitingReplyNotification[];
    unreadChats: UnreadChatNotification[];
    activity: ActivityNotification[];
};

export type Notifications = {
    count: number;
    dropdown?: NotificationDropdown;
};

export type NotificationsPageProps = {
    connectionRequests: ConnectionRequestNotification[];
    invitations: { eventId: number; eventName: string }[];
};

export type ActivityNotification = {
    id: string;
    eventId: number | null;
    message: string;
};
