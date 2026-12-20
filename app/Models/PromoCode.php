<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PromoCode
{
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM promo_codes ORDER BY is_active DESC, valid_until DESC, id DESC');
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM promo_codes WHERE id = ?', [$id]);
    }

    public static function findByCode(string $code): ?array
    {
        return Database::fetch('SELECT * FROM promo_codes WHERE UPPER(code) = UPPER(?)', [trim($code)]);
    }

    /**
     * Validate a promo code for the given ticket-fare subtotal (USD).
     *
     * @return array{ok:bool, message:string, promo:?array}
     */
    public static function validate(string $code, float $fareSubtotal): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return ['ok' => false, 'message' => 'Enter a promotion code.', 'promo' => null];
        }
        $promo = self::findByCode($code);
        if (!$promo) {
            return ['ok' => false, 'message' => 'That promotion code is not recognised.', 'promo' => null];
        }
        if (!(int) $promo['is_active']) {
            return ['ok' => false, 'message' => 'This promotion code is no longer active.', 'promo' => null];
        }
        $now = time();
        if ($promo['valid_from'] && strtotime($promo['valid_from']) > $now) {
            return ['ok' => false, 'message' => 'This promotion code is not valid yet.', 'promo' => null];
        }
        if ($promo['valid_until'] && strtotime($promo['valid_until']) < $now) {
            return ['ok' => false, 'message' => 'This promotion code has expired.', 'promo' => null];
        }
        if ($promo['usage_limit'] !== null && (int) $promo['used_count'] >= (int) $promo['usage_limit']) {
            return ['ok' => false, 'message' => 'This promotion code has reached its usage limit.', 'promo' => null];
        }
        if ($fareSubtotal + 0.0001 < (float) $promo['min_spend']) {
            return ['ok' => false, 'message' => 'This code requires a minimum ticket fare of $' . number_format((float) $promo['min_spend'], 2) . '.', 'promo' => null];
        }
        return ['ok' => true, 'message' => 'Promotion code applied.', 'promo' => $promo];
    }
}
