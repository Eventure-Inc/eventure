<?php

namespace App\Actions\EventPlanner;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GenerateThemeImage
{
    /**
     * Folder (public disk) for theme-card illustrations. They show only a
     * generic subject ("volleyball, sunglasses and palm leaves"), never
     * anything about a host or event, so one picture per subject is shared
     * by everyone.
     */
    public const string DIRECTORY = 'theme-images';

    /**
     * The most cards drawn in one request (one set of suggestions).
     */
    public const int MAX_SUBJECTS = 4;

    /**
     * Bump when the art style changes so every card is redrawn in it.
     */
    private const string STYLE_VERSION = 'v4';

    public function __construct(private readonly AskGemini $gemini) {}

    /**
     * Get the illustrations for a set of theme cards. Pictures any host
     * has seen before come straight from storage; the rest are drawn in
     * parallel with the fast illustration model. A subject whose picture
     * fails maps to null, and its card keeps its icon art.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string|null> Image URL by subject, as sent.
     *
     * @throws ValidationException
     * @throws HttpException When Gemini isn't configured and anything is missing.
     */
    public function generate(array $input): array
    {
        $validated = Validator::make($input, [
            'subjects' => ['required', 'array', 'min:1', 'max:'.self::MAX_SUBJECTS],
            'subjects.*' => ['required', 'string', 'max:120', 'distinct'],
        ])->validate();

        /** @var list<string> $subjects */
        $subjects = $validated['subjects'];
        $disk = Storage::disk('public');
        $urls = [];
        $missing = [];

        foreach ($subjects as $subject) {
            $key = $this->keyFor($subject);
            $existing = $this->find($key);

            if ($existing !== null) {
                $urls[$subject] = $disk->url($existing);
            } else {
                $missing[$key] = $subject;
            }
        }

        if ($missing === []) {
            return $urls;
        }

        $images = $this->gemini->forImages(
            array_map(fn (string $subject) => $this->prompt($subject), $missing),
            '4:3',
            config('services.gemini.illustration_model'),
        );

        foreach ($missing as $key => $subject) {
            $image = $images[$key] ?? null;

            if ($image === null) {
                $urls[$subject] = null;

                continue;
            }

            $extension = match ($image['mime_type']) {
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
                default => 'png',
            };
            $path = self::DIRECTORY."/{$key}.{$extension}";
            $disk->put($path, $image['bytes']);
            $urls[$subject] = $disk->url($path);
        }

        return $urls;
    }

    private function keyFor(string $subject): string
    {
        return sha1(self::STYLE_VERSION.'|'.mb_strtolower(PlannerCriteria::clean($subject, 120) ?? ''));
    }

    private function find(string $key): ?string
    {
        foreach (['jpg', 'png', 'webp'] as $extension) {
            $path = self::DIRECTORY."/{$key}.{$extension}";

            if (Storage::disk('public')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function prompt(string $subject): string
    {
        $subject = PlannerCriteria::clean($subject, 120);

        return <<<PROMPT
        A modern playful editorial illustration with retro graphic-design influences,
        built around: {$subject}.
        Compose the theme's signature objects as one striking, intentional graphic artwork,
        large and close up, cropped boldly at the edges like a poster:
        bold flat vector shapes with subtle hand-drawn character, fine risograph-style grain,
        confident outlines, overlapping layers and a few abstract decorative symbols
        (stars, sparkles, swirls, checkers, sunbursts) woven in.
        A bold, cohesive palette of 4-5 colors chosen to suit the theme (for example burnt
        orange, deep teal, mustard and cream for a beach day, or cherry red, ink navy,
        gold and off-white for a party). The artwork fills the whole frame edge to edge on a
        richly colored backdrop from that palette: no large empty or plain white areas.
        It should feel youthful, trendy and expressive, like a cool magazine spot
        illustration, gig poster or indie brand artwork. Playful but mature and polished.
        Avoid: kawaii or childish cartoon style, cute faces or characters, chibi, babyish
        doodles, sticker-sheet looks, excessive pastel pink, generic corporate clip art.
        Absolutely no text anywhere: no letters, numbers, signs, logos or watermarks.
        PROMPT;
    }
}
