/** The cover formats the server accepts. */
export const COVER_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/** Long edge for resized covers: sharp on wide, high-density screens. */
const MAX_EDGE = 2560;

export class CoverImageError extends Error {}

export function formatMegabytes(bytes: number): string {
    const value = bytes / 1024 / 1024;

    return `${Number.isInteger(value) ? value : value.toFixed(1)} MB`;
}

function encode(canvas: HTMLCanvasElement, quality: number): Promise<Blob> {
    return new Promise((resolve, reject) =>
        canvas.toBlob(
            (blob) => (blob ? resolve(blob) : reject(new Error('encode'))),
            'image/jpeg',
            quality,
        ),
    );
}

/**
 * Gets a chosen photo ready to upload. Photos the server can take go as
 * they are. Larger ones (phone and camera photos often are) are scaled
 * down and re-encoded as JPEG in the browser until they fit, rather than
 * failing the upload. Throws a CoverImageError with a message to show.
 */
export async function prepareCoverImage(
    file: File,
    maxBytes: number,
): Promise<File> {
    if (!COVER_IMAGE_TYPES.includes(file.type)) {
        throw new CoverImageError('Covers must be a JPG, PNG or WebP image.');
    }

    if (file.size <= maxBytes) {
        return file;
    }

    let bitmap: ImageBitmap;

    try {
        bitmap = await createImageBitmap(file);
    } catch {
        throw new CoverImageError(
            "This photo couldn't be read. Try saving it as a JPG or PNG first.",
        );
    }

    try {
        const canvas = document.createElement('canvas');
        let scale = Math.min(
            1,
            MAX_EDGE / Math.max(bitmap.width, bitmap.height),
        );

        for (let attempt = 0; attempt < 5; attempt++) {
            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
            canvas.height = Math.max(1, Math.round(bitmap.height * scale));

            const context = canvas.getContext('2d');

            if (!context) {
                break;
            }

            // A dark ground, so transparent PNGs don't turn black-on-black.
            context.fillStyle = '#0c1017';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

            const blob = await encode(canvas, attempt === 0 ? 0.86 : 0.8);

            if (blob.size <= maxBytes) {
                const name = file.name.replace(/\.[^.]+$/, '') || 'cover';

                return new File([blob], `${name}.jpg`, {
                    type: 'image/jpeg',
                    lastModified: Date.now(),
                });
            }

            scale *= 0.75;
        }
    } catch {
        // Fall through to the size message below.
    } finally {
        bitmap.close();
    }

    throw new CoverImageError(
        `This photo is too large. Covers can be up to ${formatMegabytes(maxBytes)}.`,
    );
}
