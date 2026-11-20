<?php

namespace App\Actions\EventPlanner;

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GenerateEventCover
{
    /**
     * Drafts older than this are deleted the next time the host generates one.
     */
    private const int DRAFT_LIFETIME_HOURS = 24;

    private const array EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly AskGemini $gemini) {}

    /**
     * Paint a landscape cover photo for an event theme and keep it as one
     * of the host's drafts until they create the event (CreateEvent then
     * claims it by name). Asking again for the same theme reuses the draft
     * instead of generating, and paying for, another image.
     *
     * @param  array<string, mixed>  $input
     * @return array{name: string, url: string}
     *
     * @throws ValidationException
     * @throws HttpException
     */
    public function generate(User $host, array $input): array
    {
        $validated = Validator::make($input, [
            'theme' => ['required', 'string', 'max:150'],
            'fresh' => ['sometimes', 'boolean'],
        ])->validate();

        $theme = PlannerCriteria::clean($validated['theme'], 150) ?? '';
        $disk = Storage::disk('public');
        $directory = Event::AI_COVER_DRAFTS_DIRECTORY."/{$host->id}";
        $cacheKey = "ai-cover:{$host->id}:".sha1(mb_strtolower($theme));

        if (! ($validated['fresh'] ?? false)) {
            $existing = Cache::get($cacheKey);

            if (is_string($existing) && $disk->exists("{$directory}/{$existing}")) {
                return ['name' => $existing, 'url' => $disk->url("{$directory}/{$existing}")];
            }
        }

        $this->pruneOldDrafts($directory);

        $image = $this->gemini->forImage($this->prompt($theme));
        $extension = self::EXTENSIONS[$image['mime_type']] ?? null;

        if ($extension === null) {
            throw new HttpException(502, __('No cover image came back this time.'));
        }

        $name = Str::uuid()->toString().".{$extension}";
        $disk->put("{$directory}/{$name}", $image['bytes']);
        Cache::put($cacheKey, $name, now()->addHours(self::DRAFT_LIFETIME_HOURS));

        return ['name' => $name, 'url' => $disk->url("{$directory}/{$name}")];
    }

    private function prompt(string $theme): string
    {
        return <<<PROMPT
        A high-quality, photorealistic landscape photograph to use as the cover image of an
        event invitation. Theme: {$theme}.
        Wide 16:9 composition with a clear, uncluttered area in the lower third where a title
        will be overlaid. Natural, warm, celebratory lighting, shallow depth of field, rich
        but not oversaturated colors, editorial photography style.
        Strictly no text, letters, numbers, signs or banners with writing, logos, brand names, or watermarks anywhere
        in the image. No recognizable faces in close-up.
        PROMPT;
    }

    private function pruneOldDrafts(string $directory): void
    {
        $disk = Storage::disk('public');
        $cutoff = now()->subHours(self::DRAFT_LIFETIME_HOURS)->getTimestamp();

        foreach ($disk->files($directory) as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
    }
}
