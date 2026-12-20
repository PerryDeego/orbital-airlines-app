<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Ancillary;
use App\Models\FareFamily;
use App\Models\PromoCode;
use App\Models\Setting;

/**
 * Authoritative pricing engine (FR-2.1, FR-2.4, FR-6.2).
 * Every monetary amount is handled as integer USD cents.
 * Mirrored 1:1 by public/assets/js/quote-engine.js for instant browser recalculation.
 */
final class PricingService
{
    public const SEAT_TYPES = ['standard', 'extra_legroom', 'exit_row', 'restricted'];

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return [
            'standard_seat_price'  => Setting::float('standard_seat_price', 14.00),
            'extra_legroom_price'  => Setting::float('extra_legroom_price', 32.00),
            'exit_row_price'       => Setting::float('exit_row_price', 24.00),
            'restricted_seat_price' => Setting::float('restricted_seat_price', 9.00),
            'fuel_surcharge_per_segment' => Setting::float('fuel_surcharge_per_segment', 38.00),
            'child_fare_factor'    => Setting::float('child_fare_factor', 0.75),
            'infant_fare_factor'   => Setting::float('infant_fare_factor', 0.10),
            'max_passengers'       => Setting::int('max_passengers', 9),
            'hold_minutes'         => Setting::int('hold_minutes', 15),
            'checkin_open_hours'   => Setting::int('checkin_open_hours', 48),
            'checkin_close_minutes' => Setting::int('checkin_close_minutes', 60),
            'points_per_usd_redeem' => Setting::int('points_per_usd_redeem', 100),
            'loyalty_points_per_usd' => Setting::int('loyalty_points_per_usd', 5),
        ];
    }

    /** Price of a seat in cents given its type, the selected fare family and settings. */
    public static function seatPriceCents(string $seatType, array $family, ?array $settings = null): int
    {
        $settings = $settings ?? self::settings();
        return match ($seatType) {
            'extra_legroom' => (int) round($settings['extra_legroom_price'] * 100),
            'exit_row'      => (int) round($settings['exit_row_price'] * 100),
            'restricted'    => (int) round($settings['restricted_seat_price'] * 100),
            default         => (int) ($family['seat_selection_included'] ? 0 : round($settings['standard_seat_price'] * 100)),
        };
    }

    public static function promoDiscountCents(?array $promo, int $fareCents): int
    {
        if (!$promo) {
            return 0;
        }
        if ($promo['discount_type'] === 'percent') {
            $discount = (int) round($fareCents * ((float) $promo['discount_value']) / 100);
            if ($promo['max_discount'] !== null) {
                $discount = min($discount, (int) round(((float) $promo['max_discount']) * 100));
            }
        } else {
            $discount = (int) round(((float) $promo['discount_value']) * 100);
        }
        return max(0, min($discount, $fareCents));
    }

    /**
     * Calculate a full quote.
     *
     * @param array<int, array{base_fare:float|string, is_international:bool|int}> $legs
     * @param array{adults:int, children:int, infants:int} $pax
     * @param array<int, string[]> $seatTypesByLeg leg index => list of seat types
     * @param array<int|string, int> $ancQty ancillary id => quantity
     * @param array|null $promo validated promo row or null
     * @return array<string, mixed>
     */
    public static function quote(array $legs, array $family, array $pax, array $seatTypesByLeg = [], array $ancQty = [], ?array $promo = null): array
    {
        $s = self::settings();
        $adults = max(0, (int) $pax['adults']);
        $children = max(0, (int) $pax['children']);
        $infants = max(0, (int) $pax['infants']);
        $paxCount = $adults + $children + $infants;
        $multiplier = (float) $family['price_multiplier'];

        $fareTotal = 0;
        $taxTotal = 0;
        $perSegment = [];
        $seatTotal = 0;
        $seatLines = [];

        foreach (array_values($legs) as $i => $leg) {
            $baseCents = (int) round(((float) $leg['base_fare']) * 100);
            $fareAdult = (int) round($baseCents * $multiplier);
            $fareChild = (int) round($fareAdult * $s['child_fare_factor']);
            $fareInfant = (int) round($fareAdult * $s['infant_fare_factor']);
            $segFare = $fareAdult * $adults + $fareChild * $children + $fareInfant * $infants;
            $tax = TaxEngine::segmentTax($segFare, (bool) $leg['is_international'], $paxCount, $adults, $children);

            $fareTotal += $segFare;
            $taxTotal += $tax['total_cents'];
            $perSegment[$i] = [
                'leg_index'            => $i,
                'base_fare_cents'      => $baseCents,
                'fare_adult_cents'     => $fareAdult,
                'fare_child_cents'     => $fareChild,
                'fare_infant_cents'    => $fareInfant,
                'fare_subtotal_cents'  => $segFare,
                'taxes_cents'          => $tax['total_cents'],
                'tax_percent_cents'    => $tax['percent_cents'],
                'tax_fixed_cents'      => $tax['fixed_cents'],
                'tax_fuel_cents'       => $tax['fuel_cents'],
            ];

            foreach ($seatTypesByLeg[$i] ?? [] as $seat) {
                $type = is_array($seat) ? ($seat['type'] ?? 'standard') : (string) $seat;
                $seatNumber = is_array($seat) ? ($seat['seat'] ?? '') : '';
                if (!in_array($type, self::SEAT_TYPES, true)) {
                    $type = 'standard';
                }
                $price = self::seatPriceCents($type, $family, $s);
                $seatTotal += $price;
                $seatLines[] = ['leg_index' => $i, 'seat' => $seatNumber, 'type' => $type, 'price_cents' => $price];
            }
        }

        // Ancillaries
        $ancTotal = 0;
        $ancLines = [];
        $catalog = Ancillary::activeKeyed();
        foreach ($ancQty as $id => $qty) {
            $id = (int) $id;
            $qty = max(0, (int) $qty);
            if ($qty === 0 || !isset($catalog[$id])) {
                continue;
            }
            $qty = min($qty, (int) $catalog[$id]['max_qty']);
            $unitCents = (int) round(((float) $catalog[$id]['price']) * 100);
            $total = $unitCents * $qty;
            $ancTotal += $total;
            $ancLines[] = [
                'ancillary_id' => $id,
                'code'         => $catalog[$id]['code'],
                'name'         => $catalog[$id]['name'],
                'quantity'     => $qty,
                'unit_cents'   => $unitCents,
                'total_cents'  => $total,
            ];
        }

        $discount = 0;
        if ($promo) {
            $discount = self::promoDiscountCents($promo, $fareTotal);
        }

        return [
            'currency'            => 'USD',
            'pax'                 => ['adults' => $adults, 'children' => $children, 'infants' => $infants],
            'pax_count'           => $paxCount,
            'seat_count'          => $adults + $children,
            'fare_total_cents'    => $fareTotal,
            'taxes_total_cents'   => $taxTotal,
            'seats_total_cents'   => $seatTotal,
            'ancillaries_total_cents' => $ancTotal,
            'fees_total_cents'    => 0,
            'discount_total_cents' => $discount,
            'grand_total_cents'   => $fareTotal + $taxTotal + $seatTotal + $ancTotal - $discount,
            'per_segment'         => $perSegment,
            'seat_lines'          => $seatLines,
            'ancillary_lines'     => $ancLines,
            'promo'               => $promo ? ['id' => (int) $promo['id'], 'code' => $promo['code'], 'type' => $promo['discount_type'], 'value' => (float) $promo['discount_value'], 'max_discount' => $promo['max_discount'] !== null ? (float) $promo['max_discount'] : null, 'min_spend' => (float) $promo['min_spend']] : null,
            'tax_rate_percent'    => TaxEngine::parameters(true)['percent_rate'],
        ];
    }

    /**
     * Configuration object embedded in pages for the JavaScript quote engine.
     * All money values are integer cents.
     */
    public static function configForJs(): array
    {
        $s = self::settings();
        $symbols = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'NGN' => '₦', 'JMD' => 'J$', 'CAD' => 'C$', 'AED' => 'AED', 'JPY' => '¥'];
        return [
            'currency' => current_currency(),
            'baseCurrency' => 'USD',
            'rates' => currency_rates(),
            'symbols' => $symbols,
            'settings' => [
                'standardSeatPrice'    => (int) round($s['standard_seat_price'] * 100),
                'extraLegroomPrice'    => (int) round($s['extra_legroom_price'] * 100),
                'exitRowPrice'         => (int) round($s['exit_row_price'] * 100),
                'restrictedSeatPrice'  => (int) round($s['restricted_seat_price'] * 100),
                'fuelSurchargePerSegment' => (int) round($s['fuel_surcharge_per_segment'] * 100),
                'childFareFactor'      => $s['child_fare_factor'],
                'infantFareFactor'     => $s['infant_fare_factor'],
                'maxPassengers'        => $s['max_passengers'],
                'holdMinutes'          => $s['hold_minutes'],
            ],
            'taxes' => array_map(fn ($t) => [
                'code' => $t['code'],
                'name' => $t['name'],
                'type' => $t['type'],
                'rate' => $t['type'] === 'percent' ? (float) $t['amount'] : 0.0,
                'amountCents' => $t['type'] === 'fixed' ? (int) round(((float) $t['amount']) * 100) : 0,
                'appliesTo' => $t['applies_to'],
            ], TaxEngine::activeTaxes()),
            'fareFamilies' => array_map(fn ($f) => [
                'id' => (int) $f['id'],
                'code' => $f['code'],
                'name' => $f['name'],
                'cabinClass' => $f['cabin_class'],
                'description' => $f['description'],
                'multiplier' => (float) $f['price_multiplier'],
                'handBaggageKg' => (int) $f['hand_baggage_kg'],
                'checkedBaggageKg' => (int) $f['checked_baggage_kg'],
                'checkedBaggagePieces' => (int) $f['checked_baggage_pieces'],
                'seatSelectionIncluded' => (bool) $f['seat_selection_included'],
                'loungeIncluded' => (bool) $f['lounge_included'],
                'refundable' => (bool) $f['refundable'],
                'refundFee' => (float) $f['refund_fee'],
                'changeFee' => (float) $f['change_fee'],
            ], FareFamily::all(true)),
            'ancillaries' => array_map(fn ($a) => [
                'id' => (int) $a['id'],
                'code' => $a['code'],
                'name' => $a['name'],
                'category' => $a['category'],
                'description' => $a['description'],
                'priceCents' => (int) round(((float) $a['price']) * 100),
                'unitLabel' => $a['unit_label'],
                'maxQty' => (int) $a['max_qty'],
            ], Ancillary::all(true)),
        ];
    }

    /** Validate & load a promo code row for quoting. Returns null if invalid. */
    public static function resolvePromo(?string $code, float $fareSubtotal): ?array
    {
        if ($code === null || trim($code) === '') {
            return null;
        }
        $result = PromoCode::validate($code, $fareSubtotal);
        return $result['ok'] ? $result['promo'] : null;
    }
}
