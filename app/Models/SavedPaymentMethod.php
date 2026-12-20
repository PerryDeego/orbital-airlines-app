<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class SavedPaymentMethod
{
    public static function forUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT id, stripe_payment_method_id, card_brand, card_last4, exp_month, exp_year, consented_at
             FROM saved_payment_methods WHERE user_id = ?
               AND (exp_year > YEAR(UTC_DATE()) OR (exp_year = YEAR(UTC_DATE()) AND exp_month >= MONTH(UTC_DATE())))
             ORDER BY created_at DESC',
            [$userId]
        );
    }

    public static function expiredForUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT stripe_payment_method_id FROM saved_payment_methods
             WHERE user_id = ? AND (exp_year < YEAR(UTC_DATE()) OR (exp_year = YEAR(UTC_DATE()) AND exp_month < MONTH(UTC_DATE())))',
            [$userId]
        );
    }

    public static function findForUser(int $userId, string $paymentMethodId): ?array
    {
        return Database::fetch(
            'SELECT * FROM saved_payment_methods WHERE user_id = ? AND stripe_payment_method_id = ?
               AND (exp_year > YEAR(UTC_DATE()) OR (exp_year = YEAR(UTC_DATE()) AND exp_month >= MONTH(UTC_DATE())))',
            [$userId, $paymentMethodId]
        );
    }

    public static function storeFromIntent(int $userId, array $intent): void
    {
        $paymentMethod = $intent['payment_method'] ?? null;
        $card = is_array($paymentMethod) ? ($paymentMethod['card'] ?? null) : null;
        if (!is_array($paymentMethod) || !is_array($card)) {
            return;
        }
        $month = (int) ($card['exp_month'] ?? 0);
        $year = (int) ($card['exp_year'] ?? 0);
        if ($month < 1 || $month > 12 || $year < (int) gmdate('Y') || ($year === (int) gmdate('Y') && $month < (int) gmdate('n'))) {
            return;
        }
        Database::execute(
            'INSERT INTO saved_payment_methods
                (user_id, stripe_payment_method_id, card_brand, card_last4, exp_month, exp_year, consented_at)
             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE card_brand = VALUES(card_brand), card_last4 = VALUES(card_last4),
                exp_month = VALUES(exp_month), exp_year = VALUES(exp_year), consented_at = UTC_TIMESTAMP()',
            [
                $userId,
                (string) $paymentMethod['id'],
                (string) ($card['brand'] ?? 'card'),
                (string) ($card['last4'] ?? ''),
                $month,
                $year,
            ]
        );
    }

    public static function deleteForUser(int $userId, string $paymentMethodId): void
    {
        Database::execute(
            'DELETE FROM saved_payment_methods WHERE user_id = ? AND stripe_payment_method_id = ?',
            [$userId, $paymentMethodId]
        );
    }
}
