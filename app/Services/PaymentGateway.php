<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Simulated payment gateway (card / wallet). Mirrors the validation rules of a
 * PCI-DSS compliant PSP integration: raw card data is validated in memory and
 * never stored — only the brand, last four digits and transaction reference are kept.
 *
 * Test cards:
 *   4242 4242 4242 4242  → Visa, approved
 *   5555 5555 5555 4444  → Mastercard, approved
 *   3782 822463 10005    → American Express, approved
 *   4000 0000 0000 0002  → declined by issuer
 *   4000 0000 0000 9995  → declined (insufficient funds)
 */
final class PaymentGateway
{
    public const TEST_CARDS = ['4242424242424242', '5555555555554444', '378282246310005'];
    private const DECLINED_CARDS = ['4000000000000002', '4000000000009995', '4000000000000069'];

    public static function digits(string $number): string
    {
        return preg_replace('/\D+/', '', $number) ?? '';
    }

    public static function luhn(string $number): bool
    {
        $digits = self::digits($number);
        if ($digits === '' || !ctype_digit($digits)) {
            return false;
        }
        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    public static function brand(string $number): string
    {
        $d = self::digits($number);
        if (preg_match('/^4/', $d)) {
            return 'visa';
        }
        if (preg_match('/^(5[1-5]|2(2[2-9]|[3-6]\d|7[01]|720))/', $d)) {
            return 'mastercard';
        }
        if (preg_match('/^3[47]/', $d)) {
            return 'amex';
        }
        if (preg_match('/^(6011|65|64[4-9]|622)/', $d)) {
            return 'discover';
        }
        return 'card';
    }

    /**
     * @param array{card_name?:string, card_number?:string, card_expiry?:string, card_cvv?:string} $input
     * @return array{ok:bool, errors:array<string,string>, brand:string, last4:string}
     */
    public static function validateCard(array $input): array
    {
        $errors = [];
        $name = trim((string) ($input['card_name'] ?? ''));
        $number = self::digits((string) ($input['card_number'] ?? ''));
        $expiryRaw = trim((string) ($input['card_expiry'] ?? ''));
        $cvv = trim((string) ($input['card_cvv'] ?? ''));
        $brand = self::brand($number);

        if ($name === '' || !preg_match("/^[A-Za-z][A-Za-z'\\- .]{1,59}$/", $name)) {
            $errors['card_name'] = 'Enter the cardholder name as printed on the card.';
        }
        if ($number === '' || strlen($number) < 13 || strlen($number) > 19) {
            $errors['card_number'] = 'Enter a valid card number (13-19 digits).';
        } elseif (!self::luhn($number)) {
            $errors['card_number'] = 'This card number is invalid (failed the Luhn check).';
        }

        if (!preg_match('#^(0[1-9]|1[0-2])\s*/\s*(\d{2}|\d{4})$#', $expiryRaw, $m)) {
            $errors['card_expiry'] = 'Enter the expiry date as MM/YY.';
        } else {
            $month = (int) $m[1];
            $year = (int) $m[2];
            if ($year < 100) {
                $year += 2000;
            }
            $lastDay = strtotime(sprintf('%04d-%02d-01 +1 month -1 day 23:59:59', $year, $month));
            if ($lastDay === false || $lastDay < time()) {
                $errors['card_expiry'] = 'This card has expired.';
            }
        }

        $cvvLength = $brand === 'amex' ? 4 : 3;
        if (!preg_match('/^\d{' . $cvvLength . '}$/', $cvv)) {
            $errors['card_cvv'] = "Enter the {$cvvLength}-digit security code.";
        }

        return ['ok' => $errors === [], 'errors' => $errors, 'brand' => $brand, 'last4' => substr($number, -4)];
    }

    /**
     * Charge a validated card. No card data is persisted by this method.
     *
     * @return array{approved:bool, brand:string, last4:string, ref:string, message:string}
     */
    public static function chargeCard(array $input, int $amountCents): array
    {
        $number = self::digits((string) ($input['card_number'] ?? ''));
        $brand = self::brand($number);
        $last4 = substr($number, -4);
        if ($amountCents <= 0) {
            return ['approved' => true, 'brand' => $brand, 'last4' => $last4, 'ref' => 'AUTH-' . strtoupper(bin2hex(random_bytes(5))), 'message' => 'No charge due.'];
        }
        if (in_array($number, self::DECLINED_CARDS, true)) {
            $message = $number === '4000000000009995'
                ? 'Payment declined: insufficient funds.'
                : 'Payment declined by the issuing bank. Please try another card.';
            return ['approved' => false, 'brand' => $brand, 'last4' => $last4, 'ref' => '', 'message' => $message];
        }
        return [
            'approved' => true,
            'brand'    => $brand,
            'last4'    => $last4,
            'ref'      => 'TXN-' . strtoupper(bin2hex(random_bytes(6))),
            'message'  => 'Payment authorised.',
        ];
    }

    /** Simulated digital wallet (OrbitalPay, PayPal, Apple Pay, Google Pay). */
    public static function chargeWallet(string $wallet, int $amountCents): array
    {
        $allowed = ['orbitalpay', 'paypal', 'applepay', 'googlepay'];
        if (!in_array($wallet, $allowed, true)) {
            return ['approved' => false, 'brand' => $wallet, 'last4' => '', 'ref' => '', 'message' => 'Choose a supported digital wallet.'];
        }
        return [
            'approved' => true,
            'brand'    => $wallet,
            'last4'    => '',
            'ref'      => 'WLT-' . strtoupper(bin2hex(random_bytes(6))),
            'message'  => 'Wallet payment approved.',
        ];
    }
}
