<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Audit;
use App\Core\Cache;
use App\Core\Controller;
use App\Core\Database;
use App\Models\Ancillary;
use App\Models\FareFamily;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Models\Tax;
use App\Services\TaxEngine;

/**
 * Dynamic pricing, taxes, ancillaries, promotions and platform settings (FR-6.2).
 * Accessible to administrators and revenue managers.
 */
final class PricingController extends Controller
{
    protected string $layout = 'admin/layouts/main';

    public function index(): void
    {
        $tab = in_array($_GET['tab'] ?? '', ['fares', 'ancillaries', 'taxes', 'promos', 'settings'], true) ? (string) $_GET['tab'] : 'fares';
        $this->view('admin/pricing/index', [
            'title'       => 'Pricing & revenue',
            'tab'         => $tab,
            'families'    => FareFamily::all(),
            'ancillaries' => Ancillary::all(),
            'taxes'       => Tax::all(),
            'promos'      => PromoCode::all(),
            'rates'       => currency_rates(),
            'taxParams'   => [
                'international' => TaxEngine::parameters(true),
                'domestic'      => TaxEngine::parameters(false),
            ],
        ]);
    }

    /* ------------------------------------------------------------------ Fare families */

    public function updateFamily(string $id): void
    {
        $family = FareFamily::find((int) $id);
        if (!$family) {
            flash('error', 'Fare family not found.');
            $this->redirect('/admin/pricing');
        }
        $mult = (float) $this->input('price_multiplier', $family['price_multiplier']);
        if ($mult < 0.5 || $mult > 10) {
            flash('error', 'Price multiplier must be between 0.50 and 10.00.');
            $this->redirect('/admin/pricing?tab=fares');
        }
        $data = [
            'name'         => trim((string) $this->input('name', $family['name'])) ?: $family['name'],
            'description'  => trim((string) $this->input('description', $family['description'])),
            'price_multiplier' => round($mult, 2),
            'hand_baggage_kg' => max(0, min(30, (int) $this->input('hand_baggage_kg', $family['hand_baggage_kg']))),
            'checked_baggage_kg' => max(0, min(50, (int) $this->input('checked_baggage_kg', $family['checked_baggage_kg']))),
            'checked_baggage_pieces' => max(0, min(5, (int) $this->input('checked_baggage_pieces', $family['checked_baggage_pieces']))),
            'seat_selection_included' => $this->input('seat_selection_included') ? 1 : 0,
            'lounge_included' => $this->input('lounge_included') ? 1 : 0,
            'refundable'   => $this->input('refundable') ? 1 : 0,
            'refund_fee'   => round(max(0, (float) $this->input('refund_fee', $family['refund_fee'])), 2),
            'change_fee'   => round(max(0, (float) $this->input('change_fee', $family['change_fee'])), 2),
            'is_active'    => $this->input('is_active') ? 1 : 0,
        ];
        $before = array_intersect_key($family, $data);
        Database::update('fare_families', $data, 'id = ?', [(int) $id]);
        Audit::log('pricing.fare_family_updated', 'fare_family', (int) $id, $before, $data);
        Cache::flush();
        flash('success', "Fare family {$family['code']} updated. New quotes use the new pricing immediately.");
        $this->redirect('/admin/pricing?tab=fares');
    }

    /* ------------------------------------------------------------------ Ancillaries */

    public function updateAncillary(string $id): void
    {
        $anc = Ancillary::find((int) $id);
        if (!$anc) {
            flash('error', 'Ancillary not found.');
            $this->redirect('/admin/pricing?tab=ancillaries');
        }
        $price = round((float) $this->input('price', $anc['price']), 2);
        if ($price < 0 || $price > 5000) {
            flash('error', 'Ancillary price must be between $0 and $5,000.');
            $this->redirect('/admin/pricing?tab=ancillaries');
        }
        $data = [
            'name' => trim((string) $this->input('name', $anc['name'])) ?: $anc['name'],
            'description' => trim((string) $this->input('description', $anc['description'])),
            'price' => $price,
            'unit_label' => trim((string) $this->input('unit_label', $anc['unit_label'])) ?: $anc['unit_label'],
            'max_qty' => max(1, min(20, (int) $this->input('max_qty', $anc['max_qty']))),
            'is_active' => $this->input('is_active') ? 1 : 0,
        ];
        $before = array_intersect_key($anc, $data);
        Database::update('ancillaries', $data, 'id = ?', [(int) $id]);
        Audit::log('pricing.ancillary_updated', 'ancillary', (int) $id, $before, $data);
        Cache::flush();
        flash('success', "Extra \"{$data['name']}\" updated.");
        $this->redirect('/admin/pricing?tab=ancillaries');
    }

    /* ------------------------------------------------------------------ Taxes */

    public function storeTax(): void
    {
        $data = $this->collectTaxInput();
        if ($error = $this->validateTax($data, null)) {
            flash('error', $error);
            $this->redirect('/admin/pricing?tab=taxes');
        }
        $id = Database::insert('taxes', $data);
        Audit::log('pricing.tax_created', 'tax', $id, null, $data);
        Cache::flush();
        flash('success', "Tax/charge {$data['code']} added. New quotes include it immediately.");
        $this->redirect('/admin/pricing?tab=taxes');
    }

    public function updateTax(string $id): void
    {
        $tax = Tax::find((int) $id);
        if (!$tax) {
            flash('error', 'Tax not found.');
            $this->redirect('/admin/pricing?tab=taxes');
        }
        $data = $this->collectTaxInput();
        if ($error = $this->validateTax($data, (int) $id)) {
            flash('error', $error);
            $this->redirect('/admin/pricing?tab=taxes');
        }
        $before = array_intersect_key($tax, $data);
        Database::update('taxes', $data, 'id = ?', [(int) $id]);
        Audit::log('pricing.tax_updated', 'tax', (int) $id, $before, $data);
        Cache::flush();
        flash('success', "Tax/charge {$data['code']} updated.");
        $this->redirect('/admin/pricing?tab=taxes');
    }

    public function destroyTax(string $id): void
    {
        $tax = Tax::find((int) $id);
        if (!$tax) {
            flash('error', 'Tax not found.');
            $this->redirect('/admin/pricing?tab=taxes');
        }
        Database::execute('DELETE FROM taxes WHERE id = ?', [(int) $id]);
        Audit::log('pricing.tax_deleted', 'tax', (int) $id, $tax, null);
        Cache::flush();
        flash('success', "Tax/charge {$tax['code']} removed.");
        $this->redirect('/admin/pricing?tab=taxes');
    }

    private function collectTaxInput(): array
    {
        return [
            'code'       => strtoupper(trim((string) $this->input('code', ''))),
            'name'       => trim((string) $this->input('name', '')),
            'jurisdiction' => strtoupper(trim((string) $this->input('jurisdiction', 'GLOBAL'))) ?: 'GLOBAL',
            'type'       => in_array($this->input('type'), ['percent', 'fixed'], true) ? (string) $this->input('type') : 'fixed',
            'amount'     => round(max(0, (float) $this->input('amount', 0)), 2),
            'applies_to' => in_array($this->input('applies_to'), ['all', 'international', 'domestic'], true) ? (string) $this->input('applies_to') : 'all',
            'is_active'  => $this->input('is_active') ? 1 : 0,
        ];
    }

    private function validateTax(array $data, ?int $ignoreId): ?string
    {
        if (!preg_match('/^[A-Z0-9_]{2,12}$/', $data['code'])) {
            return 'Tax code must be 2-12 uppercase letters, digits or underscores (e.g. PSC).';
        }
        if ($data['name'] === '') {
            return 'Tax name is required.';
        }
        if ($data['type'] === 'percent' && $data['amount'] > 60) {
            return 'A percentage tax above 60% looks like a mistake.';
        }
        if ($data['type'] === 'fixed' && $data['amount'] > 1000) {
            return 'A fixed charge above $1,000 looks like a mistake.';
        }
        $clash = Database::fetch('SELECT id FROM taxes WHERE code = ? AND id <> ?', [$data['code'], $ignoreId ?? 0]);
        if ($clash) {
            return "A tax with code {$data['code']} already exists.";
        }
        return null;
    }

    /* ------------------------------------------------------------------ Promo codes */

    public function storePromo(): void
    {
        $data = $this->collectPromoInput();
        if ($error = $this->validatePromo($data, null)) {
            flash('error', $error);
            $this->redirect('/admin/pricing?tab=promos');
        }
        $id = Database::insert('promo_codes', $data + ['used_count' => 0]);
        Audit::log('pricing.promo_created', 'promo_code', $id, null, $data);
        flash('success', "Promotion {$data['code']} created.");
        $this->redirect('/admin/pricing?tab=promos');
    }

    public function updatePromo(string $id): void
    {
        $promo = PromoCode::find((int) $id);
        if (!$promo) {
            flash('error', 'Promotion not found.');
            $this->redirect('/admin/pricing?tab=promos');
        }
        $data = $this->collectPromoInput();
        if ($error = $this->validatePromo($data, (int) $id)) {
            flash('error', $error);
            $this->redirect('/admin/pricing?tab=promos');
        }
        $before = array_intersect_key($promo, $data);
        Database::update('promo_codes', $data, 'id = ?', [(int) $id]);
        Audit::log('pricing.promo_updated', 'promo_code', (int) $id, $before, $data);
        flash('success', "Promotion {$data['code']} updated.");
        $this->redirect('/admin/pricing?tab=promos');
    }

    public function destroyPromo(string $id): void
    {
        $promo = PromoCode::find((int) $id);
        if (!$promo) {
            flash('error', 'Promotion not found.');
            $this->redirect('/admin/pricing?tab=promos');
        }
        Database::execute('DELETE FROM promo_codes WHERE id = ?', [(int) $id]);
        Audit::log('pricing.promo_deleted', 'promo_code', (int) $id, $promo, null);
        flash('success', "Promotion {$promo['code']} deleted.");
        $this->redirect('/admin/pricing?tab=promos');
    }

    private function collectPromoInput(): array
    {
        $toUtc = function (?string $v): ?string {
            $v = trim((string) $v);
            if ($v === '') {
                return null;
            }
            $v = str_replace('T', ' ', $v);
            if (strlen($v) === 16) {
                $v .= ':00';
            }
            $ts = strtotime($v . ' UTC');
            return $ts ? gmdate('Y-m-d H:i:s', $ts) : null;
        };
        $max = trim((string) $this->input('max_discount', ''));
        $limit = trim((string) $this->input('usage_limit', ''));
        return [
            'code'          => strtoupper(trim((string) $this->input('code', ''))),
            'description'   => trim((string) $this->input('description', '')),
            'discount_type' => $this->input('discount_type') === 'fixed' ? 'fixed' : 'percent',
            'discount_value' => round(max(0, (float) $this->input('discount_value', 0)), 2),
            'max_discount'  => $max !== '' ? round(max(0, (float) $max), 2) : null,
            'min_spend'     => round(max(0, (float) $this->input('min_spend', 0)), 2),
            'valid_from'    => $toUtc($this->input('valid_from')),
            'valid_until'   => $toUtc($this->input('valid_until')),
            'usage_limit'   => $limit !== '' ? max(1, (int) $limit) : null,
            'is_active'     => $this->input('is_active') ? 1 : 0,
        ];
    }

    private function validatePromo(array $data, ?int $ignoreId): ?string
    {
        if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $data['code'])) {
            return 'Promo code must be 3-30 uppercase letters, digits, hyphens or underscores.';
        }
        if ($data['discount_value'] <= 0) {
            return 'Discount value must be greater than zero.';
        }
        if ($data['discount_type'] === 'percent' && $data['discount_value'] > 90) {
            return 'A percentage discount cannot exceed 90%.';
        }
        if ($data['valid_from'] && $data['valid_until'] && $data['valid_until'] <= $data['valid_from']) {
            return 'The end date must be after the start date (UTC).';
        }
        $clash = Database::fetch('SELECT id FROM promo_codes WHERE code = ? AND id <> ?', [$data['code'], $ignoreId ?? 0]);
        if ($clash) {
            return "A promotion with code {$data['code']} already exists.";
        }
        return null;
    }

    /* ------------------------------------------------------------------ Settings */

    public function updateSettings(): void
    {
        $rules = [
            'fuel_surcharge_per_segment' => [0, 500, 'Fuel surcharge'],
            'standard_seat_price' => [0, 300, 'Standard seat price'],
            'extra_legroom_price' => [0, 500, 'Extra-legroom seat price'],
            'exit_row_price' => [0, 500, 'Exit-row seat price'],
            'restricted_seat_price' => [0, 300, 'Restricted seat price'],
            'child_fare_factor' => [0.1, 1.0, 'Child fare factor'],
            'infant_fare_factor' => [0.0, 1.0, 'Infant fare factor'],
            'hold_minutes' => [1, 60, 'Seat hold minutes'],
            'checkin_open_hours' => [1, 168, 'Check-in opening window'],
            'checkin_close_minutes' => [15, 360, 'Check-in closing window'],
            'max_passengers' => [1, 9, 'Maximum passengers'],
            'loyalty_points_per_usd' => [0, 100, 'Loyalty points earned per USD'],
            'points_per_usd_redeem' => [1, 1000, 'Points per USD when redeeming'],
            'cancellation_window_full_refund' => [1, 168, 'Full refund window (hours)'],
        ];
        $changes = [];
        $errors = [];
        foreach ($rules as $name => [$min, $max, $label]) {
            if (!isset($_POST[$name]) || $_POST[$name] === '') {
                continue;
            }
            $value = (float) $_POST[$name];
            if ($value < $min || $value > $max) {
                $errors[] = "{$label} must be between {$min} and {$max}.";
                continue;
            }
            $isInt = in_array($name, ['hold_minutes', 'checkin_open_hours', 'checkin_close_minutes', 'max_passengers', 'loyalty_points_per_usd', 'points_per_usd_redeem', 'cancellation_window_full_refund'], true);
            $stored = $isInt ? (string) (int) $value : number_format($value, 2, '.', '');
            if ((string) Setting::get($name, '') !== $stored) {
                $changes[$name] = ['before' => Setting::get($name), 'after' => $stored];
                Setting::set($name, $stored);
            }
        }
        if (isset($_POST['exchange_rates']) && is_array($_POST['exchange_rates'])) {
            $rates = ['USD' => 1];
            foreach (['EUR', 'GBP', 'NGN', 'JMD', 'CAD', 'AED', 'JPY'] as $cur) {
                if (isset($_POST['exchange_rates'][$cur]) && $_POST['exchange_rates'][$cur] !== '') {
                    $v = (float) $_POST['exchange_rates'][$cur];
                    if ($v <= 0 || $v > 100000) {
                        $errors[] = "Exchange rate for {$cur} is out of range.";
                        continue;
                    }
                    $rates[$cur] = $v;
                }
            }
            $ratesJson = json_encode($rates);
            if ((string) Setting::get('exchange_rates', '') !== $ratesJson) {
                $changes['exchange_rates'] = ['before' => Setting::get('exchange_rates'), 'after' => $ratesJson];
                Setting::set('exchange_rates', $ratesJson);
            }
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
            $this->redirect('/admin/pricing?tab=settings');
        }
        if ($changes) {
            Audit::log('pricing.settings_updated', 'settings', 'platform', array_map(fn ($c) => $c['before'], $changes), array_map(fn ($c) => $c['after'], $changes));
            Cache::flush();
            flash('success', count($changes) . ' setting(s) updated. Quotes and the browser calculator use the new values immediately.');
        } else {
            flash('info', 'No settings were changed.');
        }
        $this->redirect('/admin/pricing?tab=settings');
    }
}
