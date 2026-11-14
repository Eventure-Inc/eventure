import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function initials(firstName: string, lastName: string): string {
    return `${firstName.charAt(0)}${lastName.charAt(0)}`.toUpperCase();
}

/** Adds minutes to a naive "YYYY-MM-DD" + "HH:MM" pair, returning the new date/time strings. */
export function addMinutesToDateTime(
    date: string,
    time: string,
    minutesToAdd: number,
): { date: string; time: string } {
    const d = new Date(`${date}T${time}`);
    d.setMinutes(d.getMinutes() + minutesToAdd);

    const pad = (n: number) => String(n).padStart(2, '0');

    return {
        date: `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`,
        time: `${pad(d.getHours())}:${pad(d.getMinutes())}`,
    };
}
