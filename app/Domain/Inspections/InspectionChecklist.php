<?php

namespace App\Domain\Inspections;

use App\Domain\Settings\Policy;

/**
 * The paper form's page 3 (Notion "4. Inspections", paper contract coverage): 15 mechanical and safety
 * checks, 14 condition areas, the damage kinds and the four sides of the diagram.
 */
final class InspectionChecklist
{
    public const STEPS = [1 => 'Car & miles', 2 => 'Quick check', 3 => 'Damage', 4 => 'Condition', 5 => 'Sign'];

    public const CHECKS = [
        'engine_oil' => 'Engine oil',
        'brake_fluid' => 'Brake fluid (master cylinder)',
        'transmission_fluid' => 'Transmission fluid',
        'air_filter' => 'Air filter',
        'axle_fluid' => 'Rear axle fluid',
        'emissions' => 'Emissions equipment',
        'front_brakes' => 'Front brakes',
        'spare_tire' => 'Spare tire and jack',
        'rear_brakes' => 'Rear brakes',
        'tires' => 'Tire tread and pressure',
        'coolant' => 'Coolant (antifreeze)',
        'headlights' => 'Headlights, high and low',
        'turn_signals' => 'Turn signals',
        'tail_lights' => 'Brake and tail lights',
        'seatbelts' => 'Seatbelts and interior safety',
    ];

    public const AREAS = [
        'paint' => 'Paint',
        'body' => 'Body and fenders',
        'bumpers' => 'Bumpers',
        'upholstery' => 'Upholstery and headliner',
        'floor_mats' => 'Floor mats',
        'windshield' => 'Windshield',
        'other_glass' => 'Other glass',
        'tires' => 'Tires',
        'brakes' => 'Brakes',
        'mechanical' => 'Mechanical',
        'accessories' => 'Mechanical accessories',
        'air_conditioning' => 'Air conditioning',
        'accident_damage' => 'Accident damage',
        'appearance' => 'General appearance',
    ];

    public const RATINGS = ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor'];

    public const DAMAGE_KINDS = ['scratch' => 'Scratch', 'dent' => 'Dent', 'chip' => 'Chip', 'crack' => 'Crack', 'scuff' => 'Scuff', 'other' => 'Other'];

    public const SIDES = ['left' => 'Left side', 'right' => 'Right side', 'front' => 'Front', 'rear' => 'Rear'];

    /** Figma "Damage diagram" (412:5379) has five drawings; coupes use the sedan. */
    public const DIAGRAMS = ['sedan' => 'Sedan', 'coupe' => 'Sedan', 'suv' => 'SUV', 'minivan' => 'Minivan', 'van' => 'Passenger van', 'golf_car' => 'Golf car'];

    /** @return array<string, string> the quick checks the Owner kept on (Settings › Operations); all while unset */
    public static function checks(): array
    {
        return self::chosen('inspections.checks', self::CHECKS);
    }

    /** @return array<string, string> the condition areas the Owner kept on */
    public static function areas(): array
    {
        return self::chosen('inspections.areas', self::AREAS);
    }

    /**
     * @param  array<string, string>  $all
     * @return array<string, string>
     */
    private static function chosen(string $key, array $all): array
    {
        $chosen = app(Policy::class)->get($key);
        $kept = is_array($chosen) ? array_intersect_key($all, array_flip(array_map('strval', $chosen))) : [];

        return $kept === [] ? $all : $kept;
    }

    public static function diagramFor(?string $bodyType): string
    {
        return match ($bodyType) {
            'suv', 'minivan', 'van', 'golf_car' => $bodyType,
            default => 'sedan',
        };
    }

    public static function ratingRank(?string $rating): int
    {
        return ['good' => 0, 'fair' => 1, 'poor' => 2][$rating ?? 'good'] ?? 0;
    }

    /** @return array<string, array{rating: string, cost_cents: int|null, note: string|null}> */
    public static function defaultConditions(): array
    {
        return array_map(fn () => ['rating' => 'good', 'cost_cents' => null, 'note' => null], self::areas());
    }
}
