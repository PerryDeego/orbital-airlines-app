<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;

/**
 * Modular refund & passenger-rights engine (FR-4.3, NFR regulatory variance).
 *
 * Modules are evaluated in priority order:
 *   1. DOT_24H       – US DOT 24-hour reservation rule: full refund of everything paid when a
 *                      booking touching the United States is cancelled within 24 hours of ticketing
 *                      and departs at least 7 days later.
 *   2. EU_UK_RIGHTS  – EU/UK passenger rights: on non-refundable fares departing the EU/UK,
 *                      government taxes and charges are refunded.
 *   3. FARE_RULES    – Refundable families refund the fare minus the family refund fee;
 *                      non-refundable families forfeit the fare but taxes, seats and extras are returned.
 *
 * Choosing a travel voucher adds a 10% bonus to the cash refund value.
 */
final class RefundService
{
    public const EU_UK_COUNTRIES = ['FR', 'DE', 'NL', 'IT', 'ES', 'PT', 'BE', 'AT', 'IE', 'DK', 'SE', 'FI', 'PL', 'CZ', 'GR', 'HU', 'RO', 'BG', 'HR', 'SI', 'SK', 'EE', 'LV', 'LT', 'LU', 'MT', 'CY', 'GB'];
    public const VOUCHER_BONUS = 0.10;

    /**
     * @param array $booking booking row
     * @param array $segments Booking::segments() rows (must include origin_country_code/destination_country_code via join)
     * @param int $passengerCount number of passengers on the booking
     * @return array{refund_cents:int, cash_cents:int, bonus_cents:int, forfeited_cents:int, modules:array<int,string>, rule_applied:string, explanation:string, breakdown:array<int, array{label:string, amount_cents:int}>}
     */
    public static function quote(array $booking, array $segments, int $passengerCount, string $method = 'original', ?int $now = null): array
    {
        $now = $now ?? time();
        $first = $segments[0] ?? null;
        if (!$first) {
            return ['refund_cents' => 0, 'cash_cents' => 0, 'bonus_cents' => 0, 'forfeited_cents' => 0, 'modules' => [], 'rule_applied' => 'NO_SEGMENTS', 'explanation' => 'No itinerary segments found.', 'breakdown' => []];
        }

        $paidCents = (int) round(((float) $booking['grand_total']) * 100);
        $fareCents = (int) round(((float) $booking['fare_total']) * 100);
        $taxCents = (int) round(((float) $booking['taxes_total']) * 100);
        $seatCents = (int) round(((float) $booking['seats_total']) * 100);
        $ancCents = (int) round(((float) $booking['ancillaries_total']) * 100);
        $discountCents = (int) round(((float) $booking['discount_total']) * 100);
        $paxCount = max(1, $passengerCount);

        // Country codes for jurisdiction checks (fall back to route fields when joined).
        $touchUS = false;
        $departsEuUk = false;
        foreach ($segments as $i => $seg) {
            $originCc = strtoupper((string) ($seg['origin_country_code'] ?? '')) ?: self::countryCodeFromName((string) ($seg['origin_country'] ?? ''));
            $destCc = strtoupper((string) ($seg['destination_country_code'] ?? '')) ?: self::countryCodeFromName((string) ($seg['destination_country'] ?? ''));
            if ($originCc === 'US' || $destCc === 'US') {
                $touchUS = true;
            }
            if ($i === 0 && in_array($originCc, self::EU_UK_COUNTRIES, true)) {
                $departsEuUk = true;
            }
        }

        $modules = [];
        $breakdown = [];
        $refundCents = 0;
        $ruleApplied = '';
        $explanation = '';

        $confirmedTs = $booking['confirmed_at'] ? strtotime((string) $booking['confirmed_at']) : ($booking['created_at'] ? strtotime((string) $booking['created_at']) : $now);
        $departureTs = strtotime((string) $first['departure_at']);
        $windowHours = Setting::int('cancellation_window_full_refund', 24);

        if ($touchUS && ($now - $confirmedTs) <= $windowHours * 3600 && ($departureTs - $now) >= 7 * 86400) {
            /* ---------------- DOT 24-hour rule: everything refunded ---------------- */
            $modules[] = 'DOT_24H';
            $refundCents = $paidCents;
            $forfeited = 0;
            $ruleApplied = 'US DOT 24-hour rule — full refund';
            $explanation = 'Your booking touches the United States and was ticketed less than ' . $windowHours . ' hours ago with departure more than 7 days away, so the US Department of Transportation 24-hour rule gives you a full refund of all amounts paid, regardless of fare type.';
            $breakdown[] = ['label' => 'Full amount paid (fare, taxes, seats and extras)', 'amount_cents' => $paidCents];
        } else {
            /* ---------------- Fare family rules ---------------- */
            $allRefundable = true;
            $maxRefundFeeCents = 0;
            $premiumLounge = false;
            foreach ($segments as $seg) {
                if (!(int) ($seg['refundable'] ?? 0)) {
                    $allRefundable = false;
                }
                $maxRefundFeeCents = max($maxRefundFeeCents, (int) round(((float) ($seg['refund_fee'] ?? 0)) * 100));
                if ((int) ($seg['fare_lounge_included'] ?? 0)) {
                    $premiumLounge = true;
                }
            }
            $familyName = (string) ($first['fare_name'] ?? 'Economy');

            if ($allRefundable) {
                $modules[] = 'FARE_RULES';
                $feeCents = $maxRefundFeeCents * $paxCount;
                $refundCents = max(0, $paidCents - $feeCents);
                $forfeited = $paidCents - $refundCents;
                $ruleApplied = "Refundable fare ({$familyName}) — refund minus cancellation fee";
                $explanation = "Your {$familyName} fare is refundable. The fare, taxes and extras are returned minus a cancellation fee of $" . number_format($feeCents / 100, 2) . " (" . $paxCount . ' × passenger).';
                $breakdown[] = ['label' => 'Amount paid', 'amount_cents' => $paidCents];
                $breakdown[] = ['label' => "Cancellation fee ({$familyName}, {$paxCount} passenger" . ($paxCount > 1 ? 's' : '') . ')', 'amount_cents' => -$feeCents];
            } else {
                // Non-refundable fare: fare is forfeited, but taxes, seats and extras are returned.
                $modules[] = 'FARE_RULES';
                $refundableParts = max(0, $taxCents + $seatCents + $ancCents - min($discountCents, $taxCents + $seatCents + $ancCents));
                $refundCents = min($paidCents, $refundableParts);
                $forfeited = max(0, $paidCents - $refundCents);
                $ruleApplied = "Non-refundable fare ({$familyName}) — taxes, seats and extras refunded";
                $explanation = "Your {$familyName} fare is non-refundable, so the base fare is forfeited. Government taxes, seat fees and optional extras are refunded to you.";

                if ($departsEuUk) {
                    $modules[] = 'EU_UK_RIGHTS';
                    $ruleApplied .= ' · EU/UK passenger rights';
                    $explanation .= ' Because your journey departs from the EU/UK, passenger-rights rules additionally guarantee that government taxes and charges are refunded on non-refundable tickets.';
                }
                $breakdown[] = ['label' => 'Taxes, fees and carrier charges', 'amount_cents' => $taxCents];
                if ($seatCents > 0) {
                    $breakdown[] = ['label' => 'Seat selection fees', 'amount_cents' => $seatCents];
                }
                if ($ancCents > 0) {
                    $breakdown[] = ['label' => 'Optional extras (bags, lounge, insurance)', 'amount_cents' => $ancCents];
                }
                if ($discountCents > 0) {
                    $breakdown[] = ['label' => 'Promotion discount adjustment', 'amount_cents' => -min($discountCents, $refundCents)];
                }
                $breakdown[] = ['label' => 'Forfeited base fare (non-refundable)', 'amount_cents' => -$forfeited];
            }
            if ($premiumLounge) {
                $explanation .= ' Lounge access already included with your fare is non-refundable once travel begins.';
            }
        }

        $cashCents = max(0, min($refundCents, $paidCents));
        $bonusCents = 0;
        if ($method === 'voucher') {
            $bonusCents = (int) round($cashCents * self::VOUCHER_BONUS);
            $refundCents = $cashCents + $bonusCents;
            $breakdown[] = ['label' => 'Travel voucher bonus (+10%)', 'amount_cents' => $bonusCents];
            $ruleApplied .= ' · Travel voucher (+10% bonus)';
        }

        return [
            'refund_cents'    => $refundCents,
            'cash_cents'      => $cashCents,
            'bonus_cents'     => $bonusCents,
            'forfeited_cents' => max(0, $paidCents - $cashCents),
            'modules'         => $modules,
            'rule_applied'    => $ruleApplied,
            'explanation'     => $explanation,
            'breakdown'       => $breakdown,
        ];
    }

    private static function countryCodeFromName(string $country): string
    {
        return [
            'united states' => 'US', 'united kingdom' => 'GB', 'france' => 'FR', 'germany' => 'DE',
            'netherlands' => 'NL', 'italy' => 'IT', 'spain' => 'ES', 'canada' => 'CA',
        ][strtolower(trim($country))] ?? '';
    }
}
