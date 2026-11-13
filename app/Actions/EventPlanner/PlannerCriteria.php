<?php

namespace App\Actions\EventPlanner;

use Illuminate\Validation\Rule;

/**
 * What the host has told the AI planner they want, carried between turns
 * so a follow-up like "something outdoors" refines the earlier request
 * instead of starting over.
 */
final readonly class PlannerCriteria
{
    public const array BUDGETS = ['low', 'moderate', 'high'];

    public const array SETTINGS = ['indoor', 'outdoor'];

    /**
     * @param  list<string>  $requirements
     */
    public function __construct(
        public ?string $eventType = null,
        public ?string $venueType = null,
        public ?string $area = null,
        public ?int $groupSize = null,
        public ?string $budget = null,
        public ?string $setting = null,
        public array $requirements = [],
    ) {}

    /**
     * Validation rules for criteria sent back by the browser.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $prefix): array
    {
        return [
            $prefix => ['nullable', 'array'],
            "{$prefix}.event_type" => ['nullable', 'string', 'max:100'],
            "{$prefix}.venue_type" => ['nullable', 'string', 'max:100'],
            "{$prefix}.area" => ['nullable', 'string', 'max:100'],
            "{$prefix}.group_size" => ['nullable', 'integer', 'min:1', 'max:100000'],
            "{$prefix}.budget" => ['nullable', Rule::in(self::BUDGETS)],
            "{$prefix}.setting" => ['nullable', Rule::in(self::SETTINGS)],
            "{$prefix}.requirements" => ['nullable', 'array', 'max:10'],
            "{$prefix}.requirements.*" => ['string', 'max:100'],
        ];
    }

    /**
     * The JSON Schema Gemini fills in for the criteria.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'event_type' => ['type' => ['string', 'null'], 'description' => 'e.g. graduation party'],
                'venue_type' => ['type' => ['string', 'null'], 'description' => 'e.g. park pavilion, restaurant'],
                'area' => ['type' => ['string', 'null'], 'description' => 'City or neighborhood, e.g. Flint, MI'],
                'group_size' => ['type' => ['integer', 'null']],
                'budget' => ['type' => ['string', 'null'], 'enum' => [...self::BUDGETS, null]],
                'setting' => ['type' => ['string', 'null'], 'enum' => [...self::SETTINGS, null]],
                'requirements' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Other needs, e.g. swimming pool'],
            ],
            'required' => ['event_type', 'venue_type', 'area', 'group_size', 'budget', 'setting', 'requirements'],
        ];
    }

    /**
     * Build criteria from untrusted input (the browser or Gemini), keeping
     * only values that are well-formed.
     *
     * @param  array<mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        $groupSize = $values['group_size'] ?? null;

        return new self(
            eventType: self::clean($values['event_type'] ?? null, 100),
            venueType: self::clean($values['venue_type'] ?? null, 100),
            area: self::clean($values['area'] ?? null, 100),
            groupSize: is_numeric($groupSize) && (int) $groupSize > 0 ? min((int) $groupSize, 100000) : null,
            budget: in_array($values['budget'] ?? null, self::BUDGETS, true) ? $values['budget'] : null,
            setting: in_array($values['setting'] ?? null, self::SETTINGS, true) ? $values['setting'] : null,
            requirements: self::cleanList($values['requirements'] ?? [], 100, 10),
        );
    }

    /**
     * @return array{event_type: string|null, venue_type: string|null, area: string|null, group_size: int|null, budget: string|null, setting: string|null, requirements: list<string>}
     */
    public function toArray(): array
    {
        return [
            'event_type' => $this->eventType,
            'venue_type' => $this->venueType,
            'area' => $this->area,
            'group_size' => $this->groupSize,
            'budget' => $this->budget,
            'setting' => $this->setting,
            'requirements' => $this->requirements,
        ];
    }

    /**
     * Clean each string in an untrusted list, dropping blanks and repeats.
     *
     * @return list<string>
     */
    public static function cleanList(mixed $values, int $maxLength, int $maxItems): array
    {
        $cleaned = [];

        foreach (is_array($values) ? $values : [] as $value) {
            $value = self::clean($value, $maxLength);

            if ($value !== null && ! in_array($value, $cleaned, true)) {
                $cleaned[] = $value;
            }
        }

        return array_slice($cleaned, 0, $maxItems);
    }

    /**
     * Trim a model- or user-supplied string, strip control characters and
     * cap its length; blank or non-string values become null.
     */
    public static function clean(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));

        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }
}
