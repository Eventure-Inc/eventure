<?php

namespace App\Actions\EventPlanner;

/**
 * One event theme the planner offers as a card, e.g. "Backyard graduation
 * cookout". The theme the host picks becomes their event's theme, which
 * decides the backdrop painted behind the event page.
 */
final readonly class ThemeSuggestion
{
    /**
     * Tabler icons a theme card may show while (or instead of) its picture
     * loading. Kept to a fixed list so the model can't name icons that
     * don't exist.
     *
     * @var list<string>
     */
    public const array ICONS = [
        'confetti', 'cake', 'ball-volleyball', 'ball-basketball', 'ball-football', 'swimming',
        'school', 'briefcase', 'tools-kitchen-2', 'music', 'glass-full', 'tree', 'users-group',
        'gift', 'heart', 'beach', 'camera', 'palette', 'device-gamepad-2', 'run', 'book',
        'microphone-2', 'christmas-tree', 'pumpkin-scary', 'baby-carriage', 'rings',
        'building-community', 'mountain', 'coffee', 'pizza', 'grill', 'star', 'balloon', 'trophy',
    ];

    public function __construct(
        public string $title,
        public string $description,
        public string $icon,
        public string $imageSubject,
    ) {}

    /**
     * The JSON Schema Gemini fills in for one theme card.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => '2-5 words, e.g. Backyard graduation cookout'],
                'description' => ['type' => 'string', 'description' => 'One short sentence, under 90 characters'],
                'icon' => ['type' => 'string', 'enum' => self::ICONS],
                'image_subject' => ['type' => 'string', 'description' => 'What a simple illustration of this theme shows, e.g. graduation cap and diploma'],
            ],
            'required' => ['title', 'description', 'icon', 'image_subject'],
        ];
    }

    /**
     * Build a theme from untrusted model output, or null when it's unusable.
     */
    public static function fromArray(mixed $values): ?self
    {
        if (! is_array($values)) {
            return null;
        }

        $title = PlannerCriteria::clean($values['title'] ?? null, 60);

        if ($title === null) {
            return null;
        }

        $icon = $values['icon'] ?? null;

        return new self(
            title: $title,
            description: PlannerCriteria::clean($values['description'] ?? null, 140) ?? '',
            icon: is_string($icon) && in_array($icon, self::ICONS, true) ? $icon : 'confetti',
            imageSubject: PlannerCriteria::clean($values['image_subject'] ?? null, 120) ?? $title,
        );
    }

    /**
     * Clean a list of themes from the model, keeping at most four with
     * distinct titles.
     *
     * @return list<self>
     */
    public static function listFrom(mixed $values): array
    {
        $themes = [];
        $seen = [];

        foreach (is_array($values) ? $values : [] as $value) {
            $theme = self::fromArray($value);
            $key = $theme === null ? null : mb_strtolower($theme->title);

            if ($theme !== null && ! in_array($key, $seen, true)) {
                $themes[] = $theme;
                $seen[] = $key;
            }
        }

        return array_slice($themes, 0, 4);
    }

    /**
     * @return array{title: string, description: string, icon: string, imageSubject: string}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'icon' => $this->icon,
            'imageSubject' => $this->imageSubject,
        ];
    }
}
