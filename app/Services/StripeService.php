<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\SavedPaymentMethod;

final class StripeService
{
    private const API_BASE = 'https://api.stripe.com/v1';

    public static function isConfigured(): bool
    {
        return (string) config('stripe.secret_key', '') !== ''
            && (string) config('stripe.publishable_key', '') !== '';
    }

    public static function hasAnyKey(): bool
    {
        return (string) config('stripe.secret_key', '') !== ''
            || (string) config('stripe.publishable_key', '') !== '';
    }

    public static function publishableKey(): string
    {
        self::assertConfigured();
        return (string) config('stripe.publishable_key');
    }

    /** @return array{id:string,client_secret:string} */
    public static function createPaymentIntent(int $amountCents, string $holdToken, ?array $user): array
    {
        if ($amountCents <= 0) {
            throw new PaymentProviderException('The payment amount must be greater than zero.');
        }
        $intent = self::request('POST', '/payment_intents', [
            'amount' => $amountCents,
            'currency' => 'usd',
            'automatic_payment_methods[enabled]' => 'true',
            'metadata[hold_hash]' => hash('sha256', $holdToken),
            'metadata[app_user_id]' => (string) ($user['id'] ?? 0),
        ]);
        if (empty($intent['id']) || empty($intent['client_secret'])) {
            throw new PaymentProviderException('Stripe did not return a usable payment intent.');
        }
        return ['id' => (string) $intent['id'], 'client_secret' => (string) $intent['client_secret']];
    }

    public static function preparePaymentIntent(
        string $intentId,
        int $amountCents,
        string $holdToken,
        ?array $user,
        bool $saveMethod,
        string $savedMethodId
    ): array {
        self::validateIntentId($intentId);
        $intent = self::request('GET', '/payment_intents/' . rawurlencode($intentId));
        self::assertDraftIntent($intent, $amountCents, $holdToken, $user);
        if ($savedMethodId !== '' && $saveMethod) {
            throw new PaymentProviderException('That card is already saved to your account.');
        }

        $data = [];
        if ($savedMethodId !== '') {
            if (!$user) {
                throw new PaymentProviderException('Sign in to use a saved payment method.');
            }
            $saved = SavedPaymentMethod::findForUser((int) $user['id'], $savedMethodId);
            if (!$saved) {
                throw new PaymentProviderException('That saved card is unavailable. Choose a different payment method.');
            }
            $customerId = self::ensureCustomer($user);
            $data['customer'] = $customerId;
            $data['payment_method'] = $savedMethodId;
        } elseif ($saveMethod) {
            if (!$user) {
                throw new PaymentProviderException('Sign in to save a payment method.');
            }
            $data['customer'] = self::ensureCustomer($user);
            $data['setup_future_usage'] = 'off_session';
        } else {
            $data['customer'] = '';
            $data['setup_future_usage'] = '';
        }

        $updated = self::request('POST', '/payment_intents/' . rawurlencode($intentId), $data);
        if (empty($updated['client_secret'])) {
            throw new PaymentProviderException('Stripe could not prepare this payment.');
        }
        return ['client_secret' => (string) $updated['client_secret']];
    }

    /** @return array{brand:string,last4:string,ref:string,intent:array} */
    public static function verifyPaymentIntent(
        string $intentId,
        int $amountCents,
        string $holdToken,
        ?array $user,
        bool $saveMethod
    ): array {
        self::validateIntentId($intentId);
        $intent = self::request('GET', '/payment_intents/' . rawurlencode($intentId), ['expand[]' => 'payment_method']);
        self::assertDraftIntent($intent, $amountCents, $holdToken, $user);
        if (($intent['status'] ?? '') !== 'succeeded') {
            throw new PaymentProviderException('Stripe has not confirmed this payment. Please try again.');
        }
        $method = $intent['payment_method'] ?? null;
        if ($saveMethod && (
            !$user
            || empty($user['stripe_customer_id'])
            || ($intent['customer'] ?? '') !== $user['stripe_customer_id']
            || ($intent['setup_future_usage'] ?? '') !== 'off_session'
            || !is_array($method)
            || ($method['customer'] ?? '') !== $user['stripe_customer_id']
        )) {
            throw new PaymentProviderException('Stripe could not verify the customer for the requested saved card.');
        }

        if (!is_array($method) || !is_array($method['card'] ?? null)) {
            throw new PaymentProviderException('Stripe did not return the card details needed to complete this booking.');
        }

        return [
            'brand' => (string) ($method['card']['brand'] ?? 'card'),
            'last4' => (string) ($method['card']['last4'] ?? ''),
            'ref' => (string) $intent['id'],
            'intent' => $intent,
        ];
    }

    public static function detachPaymentMethod(string $paymentMethodId, string $customerId): void
    {
        if (!preg_match('/^pm_[A-Za-z0-9]+$/', $paymentMethodId)) {
            throw new PaymentProviderException('The saved payment method is invalid.');
        }
        $existing = self::request('GET', '/payment_methods/' . rawurlencode($paymentMethodId));
        $existingCustomer = (string) ($existing['customer'] ?? '');
        if ($existingCustomer !== '' && $existingCustomer !== $customerId) {
            throw new PaymentProviderException('That saved card does not belong to this account.');
        }
        if ($existingCustomer === '') {
            return;
        }
        $method = self::request('POST', '/payment_methods/' . rawurlencode($paymentMethodId) . '/detach');
        if (($method['customer'] ?? null) !== null && ($method['customer'] ?? '') !== $customerId) {
            throw new PaymentProviderException('Stripe returned a different customer for this payment method.');
        }
    }

    public static function removeExpiredSavedMethods(array $user): void
    {
        $expired = SavedPaymentMethod::expiredForUser((int) $user['id']);
        if (!$expired) {
            return;
        }
        $customerId = trim((string) ($user['stripe_customer_id'] ?? ''));
        foreach ($expired as $method) {
            $paymentMethodId = (string) $method['stripe_payment_method_id'];
            if ($customerId !== '') {
                self::detachPaymentMethod($paymentMethodId, $customerId);
            } elseif (self::isConfigured()) {
                throw new PaymentProviderException('The expired saved cards could not be matched to a Stripe customer.');
            }
            SavedPaymentMethod::deleteForUser((int) $user['id'], $paymentMethodId);
        }
    }

    private static function ensureCustomer(array $user): string
    {
        $customerId = trim((string) ($user['stripe_customer_id'] ?? ''));
        if ($customerId !== '') {
            return $customerId;
        }

        $customer = self::request('POST', '/customers', [
            'email' => (string) $user['email'],
            'name' => trim((string) $user['first_name'] . ' ' . (string) $user['last_name']),
            'metadata[app_user_id]' => (string) $user['id'],
        ]);
        if (empty($customer['id'])) {
            throw new PaymentProviderException('Stripe could not create a customer profile.');
        }
        $customerId = (string) $customer['id'];
        Database::update('users', ['stripe_customer_id' => $customerId], 'id = ?', [(int) $user['id']]);
        return $customerId;
    }

    private static function assertDraftIntent(array $intent, int $amountCents, string $holdToken, ?array $user): void
    {
        if (
            (int) ($intent['amount'] ?? 0) !== $amountCents
            || strtolower((string) ($intent['currency'] ?? '')) !== 'usd'
            || !hash_equals(hash('sha256', $holdToken), (string) ($intent['metadata']['hold_hash'] ?? ''))
            || (string) ($intent['metadata']['app_user_id'] ?? '') !== (string) ($user['id'] ?? 0)
        ) {
            throw new PaymentProviderException('This payment no longer matches your checkout. Please refresh and try again.');
        }
    }

    private static function validateIntentId(string $intentId): void
    {
        if (!preg_match('/^pi_[A-Za-z0-9]+$/', $intentId)) {
            throw new PaymentProviderException('The Stripe payment reference is invalid.');
        }
    }

    private static function assertConfigured(): void
    {
        $secret = (string) config('stripe.secret_key', '');
        $publishable = (string) config('stripe.publishable_key', '');
        if (!str_starts_with($secret, 'sk_test_') || !str_starts_with($publishable, 'pk_test_')) {
            throw new PaymentProviderException('Configure matching Stripe test keys before enabling card payments.');
        }
        if (!extension_loaded('curl')) {
            throw new PaymentProviderException('The PHP cURL extension is required for Stripe payments.');
        }
    }

    private static function request(string $method, string $path, array $data = []): array
    {
        self::assertConfigured();
        $secret = (string) config('stripe.secret_key');
        $url = self::API_BASE . $path;
        $curl = curl_init();
        if ($curl === false) {
            throw new PaymentProviderException('Stripe could not be reached. Please try again.');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => $secret . ':',
            CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($method === 'GET') {
            if ($data) {
                $url .= '?' . http_build_query($data);
            }
        } elseif ($data) {
            $options[CURLOPT_POSTFIELDS] = http_build_query($data);
        }
        $options[CURLOPT_URL] = $url;
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if (!is_string($body)) {
            error_log('Stripe request failed: ' . $curlError);
            throw new PaymentProviderException('Stripe could not be reached. Please try again.');
        }
        $response = json_decode($body, true);
        if (!is_array($response) || $status < 200 || $status >= 300) {
            $type = is_array($response) ? (string) ($response['error']['type'] ?? 'api_error') : 'invalid_response';
            error_log('Stripe API error: HTTP ' . $status . ' (' . $type . ')');
            throw new PaymentProviderException('Stripe could not complete the request. Check your Stripe test configuration and try again.');
        }
        return $response;
    }
}
