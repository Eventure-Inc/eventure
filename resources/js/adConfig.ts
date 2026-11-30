type Ad = {
    image: string;
    url: string;
    alt: string;
};

type AdSet = {
    top: Ad;
    left: Ad;
    right: Ad;
};

const pageAds: Record<string, AdSet> = {
    Home: {
        top: {
            image: '/images/ads/domino-1.png',
            url: 'https://www.dominos.com/',
            alt: "Domino's advertisement",
        },
        left: {
            image: '/images/ads/pizza-hut-1.png',
            url: 'https://www.pizzahut.com/',
            alt: 'Pizza Hut advertisement',
        },
        right: {
            image: '/images/ads/target-1.png',
            url: 'https://www.target.com/',
            alt: 'Target advertisement',
        },
    },

    People: {
        top: {
            image: '/images/ads/people-top.png',
            url: 'https://www.starbucks.com/',
            alt: 'Starbucks advertisement',
        },
        left: {
            image: '/images/ads/people-left.png',
            url: 'https://www.mcdonalds.com/',
            alt: "McDonald's advertisement",
        },
        right: {
            image: '/images/ads/people-right.png',
            url: 'https://www.panerabread.com/',
            alt: 'Panera Bread advertisement',
        },
    },

    Calendar: {
        top: {
            image: '/images/ads/calender-top.png',
            url: 'https://www.eventbrite.com/',
            alt: 'Eventbrite advertisement',
        },
        left: {
            image: '/images/ads/calender-left.png',
            url: 'https://www.ticketmaster.com/',
            alt: 'Ticketmaster advertisement',
        },
        right: {
            image: '/images/ads/calender-right.png',
            url: 'https://www.stubhub.com/',
            alt: 'StubHub advertisement',
        },
    },
    PeopleInvites: {
        top: {
            image: '/images/ads/invites-top.png',
            url: 'https://www.amazon.com/',
            alt: 'Amazon advertisement',
        },
        left: {
            image: '/images/ads/invites-left.png',
            url: 'https://www.walmart.com/',
            alt: 'Walmart advertisement',
        },
        right: {
            image: '/images/ads/invites-right.png',
            url: 'https://www.bestbuy.com/',
            alt: 'Best Buy advertisement',
        },
    },
    
    'events/Show': {
        top: {
            image: '/images/ads/event-top.png',
            url: 'https://www.amctheatres.com/',
            alt: 'AMC Theatres advertisement',
        },
        left: {
            image: '/images/ads/event-left.png',
            url: 'https://www.daveandbusters.com/',
            alt: "Dave & Buster's advertisement",
        },
        right: {
            image: '/images/ads/event-right.png',
            url: 'https://www.cinemark.com/',
            alt: 'Cinemark advertisement',
        },
    },
    Notifications: {
        top: {
            image: '/images/ads/notifications-top.png',
            url: 'https://www.spotify.com/',
            alt: 'Spotify advertisement',
        },
        left: {
            image: '/images/ads/notifications-left.png',
            url: 'https://www.netflix.com/',
            alt: 'Netflix advertisement',
        },
        right: {
            image: '/images/ads/notifications-right.png',
            url: 'https://www.hulu.com/',
            alt: 'Hulu advertisement',
        },
    },
    Profile: {
        top: {
            image: '/images/ads/profile-top.png',
            url: 'https://www.nike.com/',
            alt: 'Nike advertisement',
        },
        left: {
            image: '/images/ads/profile-left.png',
            url: 'https://www.adidas.com/',
            alt: 'Adidas advertisement',
        },
        right: {
            image: '/images/ads/profile-right.png',
            url: 'https://www.puma.com/',
            alt: 'Puma advertisement',
        },
    },
    'admin/Users': {
        top: {
            image: '/images/ads/admin-top.png',
            url: 'https://www.microsoft.com/',
            alt: 'Microsoft advertisement',
        },
        left: {
            image: '/images/ads/admin-left.png',
            url: 'https://www.dell.com/',
            alt: 'Dell advertisement',
        },
        right: {
            image: '/images/ads/admin-right.png',
            url: 'https://www.hp.com/',
            alt: 'HP advertisement',
        },
    },
    Help: {
        top: {
            image: '/images/ads/help-top.png',
            url: 'https://www.google.com/',
            alt: 'Google advertisement',
        },
        left: {
            image: '/images/ads/help-left.png',
            url: 'https://www.samsung.com/',
            alt: 'Samsung advertisement',
        },
        right: {
            image: '/images/ads/help-right.png',
            url: 'https://www.apple.com/',
            alt: 'Apple advertisement',
        },
    },
};

export function getPageAds(page: string): AdSet | undefined {
    return pageAds[page];
}