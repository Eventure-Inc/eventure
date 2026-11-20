import { themeImages } from '@/routes/event-planner';
import { http } from '@inertiajs/core';
import { reactive } from 'vue';

/**
 * Theme-card illustrations by subject: a URL once drawn, null if it
 * couldn't be, absent while unknown. Shared by every card, so a theme
 * that comes up again shows its picture instantly.
 */
export const themeImageUrls = reactive<Record<string, string | null>>({});

const pending = new Set<string>();

/**
 * Fetch the illustrations for a set of theme cards in one request; the
 * server draws any missing ones in parallel.
 */
export async function loadThemeImages(subjects: string[]): Promise<void> {
    const wanted = [...new Set(subjects)]
        .filter(
            (subject) => !(subject in themeImageUrls) && !pending.has(subject),
        )
        .slice(0, 4);

    if (wanted.length === 0) {
        return;
    }

    wanted.forEach((subject) => pending.add(subject));

    try {
        const response = await http.getClient().request({
            method: 'post',
            url: themeImages.url(),
            data: { subjects: wanted },
            headers: { Accept: 'application/json' },
        });
        const body = JSON.parse(response.data) as {
            images?: Record<string, string | null>;
        };

        wanted.forEach(
            (subject) =>
                (themeImageUrls[subject] = body.images?.[subject] ?? null),
        );
    } catch {
        // Cards keep their icon art.
        wanted.forEach((subject) => (themeImageUrls[subject] = null));
    } finally {
        wanted.forEach((subject) => pending.delete(subject));
    }
}
