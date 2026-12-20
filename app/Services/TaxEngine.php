<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use App\Models\Tax;

/**
 * Modular tax & carrier-charge engine (FR-6.2).
 *
 * The same rules are mirrored in public/assets/js/quote-engine.js so browser
 * calculations match the authoritative server quote to the cent.
 *
 *  - Percent taxes apply to the passenger fare subtotal of each segment.
 *  - Fixed taxes apply per passenger (adult, child and infant) per segment.
 *  - The fuel surcharge applies per adult and child per segment (lap infants exempt).
 */
final class TaxEngine
{
    private static ?array $taxes = null;

    /** @return array<int, array> */
    public static function activeTaxes(): array
    {
        if (self::$taxes === null) {
            self::$taxes = Tax::active();
        }
        return self::$taxes;
    }

    public static function reset(): void
    {
        self::$taxes = null;
    }

    /** @return array<int, array> taxes that apply to an international or domestic segment */
    public static function applicable(bool $international): array
    {
        $scope = $international ? 'international' : 'domestic';
        return array_values(array_filter(self::activeTaxes(), fn ($t) => $t['applies_to'] === 'all' || $t['applies_to'] === $scope));
    }

    /** @return array{percent_rate:float, fixed_cents:int, fuel_cents:int} per-passenger parameters for a scope */
    public static function parameters(bool $international): array
    {
        $percent = 0.0;
        $fixed = 0;
        foreach (self::applicable($international) as $tax) {
            if ($tax['type'] === 'percent') {
                $percent += (float) $tax['amount'];
            } else {
                $fixed += (int) round(((float) $tax['amount']) * 100);
            }
        }
        return [
            'percent_rate' => $percent,
            'fixed_cents'  => $fixed,
            'fuel_cents'   => (int) round(Setting::float('fuel_surcharge_per_segment', 0) * 100),
        ];
    }

    /**
     * @return array{percent_cents:int, fixed_cents:int, fuel_cents:int, total_cents:int, percent_rate:float, fixed_per_pax_cents:int, fuel_per_pax_cents:int}
     */
    public static function segmentTax(int $segFareCents, bool $international, int $paxCount, int $adults, int $children): array
    {
        $p = self::parameters($international);
        $percentCents = (int) round($segFareCents * $p['percent_rate'] / 100);
        $fixedCents = $p['fixed_cents'] * $paxCount;
        $fuelCents = $p['fuel_cents'] * ($adults + $children);
        return [
            'percent_cents'      => $percentCents,
            'fixed_cents'        => $fixedCents,
            'fuel_cents'         => $fuelCents,
            'total_cents'        => $percentCents + $fixedCents + $fuelCents,
            'percent_rate'       => $p['percent_rate'],
            'fixed_per_pax_cents' => $p['fixed_cents'],
            'fuel_per_pax_cents' => $p['fuel_cents'],
        ];
    }

    /** Breakdown rows for an itinerary (used on invoices / admin views). */
    public static function describe(bool $international, int $paxCount, int $adults, int $children): array
    {
        $rows = [];
        foreach (self::applicable($international) as $tax) {
            $scope = $international ? 'International' : 'Domestic';
            if ($tax['type'] === 'percent') {
                $rows[] = ['code' => $tax['code'], 'name' => $tax['name'], 'display' => rtrim(rtrim(number_format((float) $tax['amount'], 2, '.', ''), '0'), '.') . '% of fare'];
            } else {
                $rows[] = ['code' => $tax['code'], 'name' => $tax['name'], 'display' => '$' . number_format((float) $tax['amount'], 2) . ' per passenger'];
            }
        }
        $fuel = Setting::float('fuel_surcharge_per_segment', 0);
        if ($fuel > 0) {
            $rows[] = ['code' => 'YQ', 'name' => 'Carrier fuel surcharge', 'display' => '$' . number_format($fuel, 2) . ' per adult/child'];
        }
        return $rows;
    }
}
