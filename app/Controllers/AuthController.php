<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\SensitiveData;
use App\Core\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\User;
use App\Models\PasswordReset;
use App\Models\SavedPaymentMethod;
use App\Models\SavedTravelDocument;
use App\Services\PaymentProviderException;
use App\Services\StripeService;

final class AuthController extends Controller
{
    private const STAFF_ROLES = ['admin', 'revenue_manager', 'support'];

    /* ------------------------------------------------------------------ Passenger / general login */

    public function loginForm(): void
    {
        $this->view('passenger/auth/login', [
            'title' => 'Sign in',
            'old'   => $_SESSION['auth_old'] ?? ['email' => ''],
            'error' => $_SESSION['auth_error'] ?? null,
            'benefitPreview' => $_SESSION['login_benefit_preview'] ?? null,
        ]);
        unset($_SESSION['auth_old'], $_SESSION['auth_error']);
    }

    public function login(): void
    {
        $email = strtolower(trim((string) $this->input('email', '')));
        $password = (string) $this->input('password', '');

        if ($this->throttled()) {
            flash('error', 'Too many sign-in attempts. Please wait a few minutes and try again.');
            $_SESSION['auth_old'] = ['email' => $email];
            $this->redirect('/login');
        }
        $user = User::findByEmail($email);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->recordFailure();
            $_SESSION['auth_old'] = ['email' => $email];
            $_SESSION['auth_error'] = 'The email address or password is incorrect.';
            $this->redirect('/login');
        }
        if (!(int) $user['is_active']) {
            $_SESSION['auth_old'] = ['email' => $email];
            $_SESSION['auth_error'] = 'This account has been deactivated. Please contact support.';
            $this->redirect('/login');
        }
        unset($_SESSION['login_failures']);
        AuthMiddleware::login($user);
        $this->afterLogin($user);
    }

    /* ------------------------------------------------------------------ Password recovery */

    public function forgotPasswordForm(): void
    {
        $this->view('passenger/auth/forgot-password', [
            'title' => 'Forgot password',
            'old' => $_SESSION['forgot_password_email'] ?? '',
        ]);
        unset($_SESSION['forgot_password_email']);
    }

    public function forgotPassword(): void
    {
        $email = strtolower(trim((string) $this->input('email', '')));
        $_SESSION['forgot_password_email'] = $email;

        if ($this->passwordResetThrottled()) {
            flash('error', 'Too many password reset requests. Please wait 10 minutes and try again.');
            $this->redirect('/forgot-password');
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email address.');
            $this->redirect('/forgot-password');
        }

        $this->recordPasswordResetRequest();

        $user = User::findByEmail($email);
        if ($user && (int) $user['is_active']) {
            $token = PasswordReset::create((int) $user['id']);

            $resetUrl = url('/reset-password/' . $token, []);
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $absoluteUrl = $scheme . '://' . $host . $resetUrl;

            \App\Core\Mailer::send(
                $email,
                'Reset your Orbital Airlines password',
                '<h2>Reset your password</h2>'
                    . '<p>We received a request to reset the password for your Orbital Airlines account.</p>'
                    . '<p><a href="' . e($absoluteUrl) . '">Reset my password</a></p>'
                    . '<p>This link expires in 30 minutes. If you did not request it, you can ignore this email.</p>'
            );
            Audit::log('auth.password_reset_requested', 'user', (int) $user['id'], null, ['email' => $email]);
        }

        unset($_SESSION['forgot_password_email']);
        flash('success', 'If an account matches that email, a password reset link has been sent.');
        $this->redirect('/login');
    }

    public function resetPasswordForm(string $token): void
    {
        $reset = PasswordReset::findValid($token);
        $valid = $reset !== null;

        $this->view('passenger/auth/reset-password', [
            'title' => 'Reset password',
            'token' => $valid ? $token : '',
            'valid' => $valid,
        ]);
    }

    public function resetPassword(string $token): void
    {
        $reset = PasswordReset::findValid($token);
        $valid = $reset !== null;

        if (!$valid) {
            flash('error', 'This password reset link is invalid or has expired.');
            $this->redirect('/forgot-password');
        }

        $password = (string) $this->input('password', '');
        $confirmation = (string) $this->input('password_confirm', '');
        $passwordError = PasswordReset::validatePasswordPair($password, $confirmation);
        if ($passwordError !== null) {
            flash('error', $passwordError);
            $this->redirect('/reset-password/' . $token);
        }

        $consumed = Database::transaction(function () use ($token, $password, $reset): ?array {
            $consumedReset = PasswordReset::consume($token);
            if (!$consumedReset) {
                return null;
            }
            Database::update(
                'users',
                ['password_hash' => password_hash($password, PASSWORD_DEFAULT)],
                'id = ?',
                [(int) $consumedReset['user_id']]
            );
            return $consumedReset;
        });
        if (!$consumed) {
            flash('error', 'This password reset link has already been used or has expired.');
            $this->redirect('/forgot-password');
        }

        PasswordReset::deleteExpired();
        $userId = (int) $consumed['user_id'];
        Audit::log('auth.password_reset', 'user', $userId);
        $_SESSION['password_reset_success'] = true;
        $this->redirect('/reset-success');
    }

    public function resetSuccess(): void
    {
        if (empty($_SESSION['password_reset_success'])) {
            $this->redirect('/login');
        }
        unset($_SESSION['password_reset_success']);
        $this->view('passenger/auth/reset-success', ['title' => 'Password reset']);
    }

    public function adminLoginForm(): void
    {
        $this->view('admin/auth/login', [
            'title' => 'Staff sign in',
            'old'   => $_SESSION['auth_old'] ?? ['email' => ''],
            'error' => $_SESSION['auth_error'] ?? null,
        ]);
        unset($_SESSION['auth_old'], $_SESSION['auth_error']);
    }

    public function adminLogin(): void
    {
        $email = strtolower(trim((string) $this->input('email', '')));
        $password = (string) $this->input('password', '');
        if ($this->throttled()) {
            flash('error', 'Too many sign-in attempts. Please wait a few minutes and try again.');
            $this->redirect('/admin/login');
        }
        $user = User::findByEmail($email);
        if (!$user || !password_verify($password, $user['password_hash']) || !in_array($user['role'], self::STAFF_ROLES, true) || !(int) $user['is_active']) {
            $this->recordFailure();
            $_SESSION['auth_old'] = ['email' => $email];
            $_SESSION['auth_error'] = 'Invalid staff credentials, or this account does not have staff access.';
            $this->redirect('/admin/login');
        }
        unset($_SESSION['login_failures']);
        AuthMiddleware::login($user);
        $intended = $_SESSION['intended_url'] ?? null;
        unset($_SESSION['intended_url']);
        if ($intended && str_contains($intended, '/admin')) {
            header('Location: ' . $intended);
            exit;
        }
        $this->redirect('/admin');
    }

    private function afterLogin(array $user): void
    {
        $this->setLoginBenefitPreview($user);
        $intended = $_SESSION['intended_url'] ?? null;
        unset($_SESSION['intended_url']);
        Audit::log('auth.login', 'user', (int) $user['id'], null, ['email' => $user['email'], 'role' => $user['role']], [
            'id' => (int) $user['id'], 'email' => $user['email'], 'role' => $user['role'],
        ]);
        if ($intended && is_string($intended) && !preg_match('#^https?://#i', $intended)) {
            header('Location: ' . $intended);
            exit;
        }
        if (in_array($user['role'], self::STAFF_ROLES, true)) {
            $this->redirect('/admin');
        }
        $this->redirect('/account');
    }

    private function throttled(): bool
    {
        $failures = array_filter($_SESSION['login_failures'] ?? [], fn ($t) => $t > time() - 600);
        $_SESSION['login_failures'] = $failures;
        return count($failures) >= 6;
    }

    private function recordFailure(): void
    {
        $_SESSION['login_failures'][] = time();
    }

    private function passwordResetThrottled(): bool
    {
        $requests = array_filter(
            $_SESSION['password_reset_requests'] ?? [],
            fn ($timestamp) => $timestamp > time() - 600
        );
        $_SESSION['password_reset_requests'] = $requests;
        return count($requests) >= 3;
    }

    private function recordPasswordResetRequest(): void
    {
        $_SESSION['password_reset_requests'][] = time();
    }

    private function setLoginBenefitPreview(array $user): void
    {
        $points = (int) ($user['loyalty_points'] ?? 0);
        $tier = (string) ($user['loyalty_tier'] ?? 'member');
        $now = gmdate('Y-m-d H:i:s');
        $upcoming = [];
        $nextTrip = null;
        foreach (User::bookings((int) $user['id']) as $booking) {
            if (
                in_array($booking['status'], ['confirmed', 'checked_in'], true)
                && ($booking['first_departure'] ?? '') > $now
            ) {
                $upcoming[] = $booking;
                if ($nextTrip === null || $booking['first_departure'] < $nextTrip['first_departure']) {
                    $nextTrip = $booking;
                }
            }
        }

        $nextTier = match ($tier) {
            'member' => ['name' => 'Silver', 'points' => 2000],
            'silver' => ['name' => 'Gold', 'points' => 20000],
            'gold' => ['name' => 'Platinum', 'points' => 50000],
            default => null,
        };
        $_SESSION['login_benefit_preview'] = [
            'points' => $points,
            'tier' => title_case($tier),
            'tier_key' => $tier,
            'upcoming_count' => count($upcoming),
            'next_trip' => $nextTrip ? [
                'route' => (string) ($nextTrip['route_label'] ?? ''),
                'departure' => (string) $nextTrip['first_departure'],
                'pnr' => (string) $nextTrip['pnr'],
            ] : null,
            'next_tier' => $nextTier,
            'points_to_next' => $nextTier ? max(0, (int) $nextTier['points'] - $points) : 0,
        ];
    }

    /* ------------------------------------------------------------------ Registration */

    public function registerForm(): void
    {
        $this->view('passenger/auth/register', [
            'title'  => 'Create an account',
            'old'    => $_SESSION['register_old'] ?? [],
            'errors' => $_SESSION['register_errors'] ?? [],
        ]);
        unset($_SESSION['register_old'], $_SESSION['register_errors']);
    }

    public function register(): void
    {
        $in = [
            'first_name' => trim((string) $this->input('first_name', '')),
            'last_name'  => trim((string) $this->input('last_name', '')),
            'email'      => strtolower(trim((string) $this->input('email', ''))),
            'phone'      => trim((string) $this->input('phone', '')),
            'password'   => (string) $this->input('password', ''),
            'password_confirm' => (string) $this->input('password_confirm', ''),
            'marketing_consent' => $this->input('marketing_consent') ? 1 : 0,
        ];
        $v = new Validator();
        $v->personName('first_name', $in['first_name'], 'First name');
        $v->personName('last_name', $in['last_name'], 'Last name');
        $v->email('email', $in['email']);
        if ($in['phone'] !== '') {
            $v->phone('phone', $in['phone']);
        }
        if (strlen($in['password']) < 8 || !preg_match('/[A-Za-z]/', $in['password']) || !preg_match('/\d/', $in['password'])) {
            $v->add('password', 'Password must be at least 8 characters and include a letter and a number.');
        }
        if ($in['password'] !== $in['password_confirm']) {
            $v->add('password_confirm', 'Passwords do not match.');
        }
        if (!$v->fails() && User::findByEmail($in['email'])) {
            $v->add('email', 'An account with this email already exists. Try signing in instead.');
        }
        if (!$this->input('terms')) {
            $v->add('terms', 'Please accept the terms of carriage and privacy policy.');
        }
        if ($v->fails()) {
            $_SESSION['register_errors'] = $v->errors();
            $_SESSION['register_old'] = $in;
            flash('error', 'Please correct the highlighted fields.');
            $this->redirect('/register');
        }
        $id = User::create([
            'first_name' => $in['first_name'],
            'last_name'  => $in['last_name'],
            'email'      => $in['email'],
            'password'   => $in['password'],
            'phone'      => $in['phone'] !== '' ? $in['phone'] : null,
            'marketing_consent' => $in['marketing_consent'],
            'role'       => 'passenger',
        ]);
        $user = User::find($id);
        AuthMiddleware::login($user);
        Audit::log('auth.registered', 'user', $id, null, ['email' => $in['email']]);
        flash('success', 'Welcome aboard, ' . $in['first_name'] . '! Your Orbital Miles account is ready.');
        $this->redirect('/account');
    }

    public function logout(): void
    {
        $actor = Audit::currentActor();
        $user = $this->currentUser();
        if ($user) {
            $this->setLoginBenefitPreview($user);
        }
        if (!empty($actor['id'])) {
            Audit::log('auth.logout', 'user', (string) $actor['id'], null, ['email' => $actor['email']], $actor);
        }
        AuthMiddleware::logout();
        session_regenerate_id(true);
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        flash('info', 'You have been signed out securely.');
        $this->redirect('/');
    }

    /* ------------------------------------------------------------------ Account area */

    public function account(): void
    {
        $user = $this->requireUser();
        try {
            StripeService::removeExpiredSavedMethods($user);
        } catch (PaymentProviderException $e) {
            flash('warning', $e->getMessage());
        }
        $bookings = Database::fetchAll(
            'SELECT b.*, (SELECT CONCAT(ao.iata, " → ", ad.iata) FROM booking_segments s JOIN flights f ON f.id = s.flight_id JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id WHERE s.booking_id = b.id ORDER BY s.leg_index LIMIT 1) AS route_label,
                    (SELECT MIN(f.departure_at) FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = b.id) AS first_departure,
                    (SELECT COUNT(*) FROM booking_passengers p WHERE p.booking_id = b.id) AS passenger_count
             FROM bookings b WHERE b.user_id = ? ORDER BY b.created_at DESC',
            [$user['id']]
        );
        foreach ($bookings as $b) {
            // Owners can open their bookings directly in Manage My Booking.
            $_SESSION['manage_access'][$b['pnr']] = true;
        }
        $nextTier = match ($user['loyalty_tier']) {
            'member' => ['name' => 'Silver', 'points' => 2000],
            'silver' => ['name' => 'Gold', 'points' => 20000],
            'gold'   => ['name' => 'Platinum', 'points' => 50000],
            default  => null,
        };
        $this->view('passenger/account/index', [
            'title'    => 'My account',
            'user'     => $user,
            'bookings' => $bookings,
            'nextTier' => $nextTier,
            'savedTravelDocument' => SavedTravelDocument::forAccount((int) $user['id']),
            'savedPaymentMethods' => SavedPaymentMethod::forUser((int) $user['id']),
            'passportSavingEnabled' => SensitiveData::isConfigured(),
            'stripeSavingEnabled' => StripeService::isConfigured(),
        ]);
    }

    public function deleteSavedPassport(): void
    {
        $user = $this->requireUser();
        SavedTravelDocument::deleteForUser((int) $user['id']);
        Audit::log('account.passport_deleted', 'user', (int) $user['id']);
        flash('success', 'Your saved passport details have been removed.');
        $this->redirect('/account#travel-documents');
    }

    public function deleteSavedPaymentMethod(string $paymentMethodId): void
    {
        $user = $this->requireUser();
        $saved = SavedPaymentMethod::findForUser((int) $user['id'], $paymentMethodId);
        if (!$saved) {
            flash('error', 'That saved card is no longer available.');
            $this->redirect('/account#payment-methods');
        }
        if (!StripeService::isConfigured() || empty($user['stripe_customer_id'])) {
            flash('error', 'Stripe is not configured, so the saved card could not be detached.');
            $this->redirect('/account#payment-methods');
        }
        try {
            StripeService::detachPaymentMethod($paymentMethodId, (string) $user['stripe_customer_id']);
            SavedPaymentMethod::deleteForUser((int) $user['id'], $paymentMethodId);
        } catch (PaymentProviderException $e) {
            flash('error', $e->getMessage());
            $this->redirect('/account#payment-methods');
        }
        Audit::log('account.payment_method_deleted', 'user', (int) $user['id']);
        flash('success', 'Your saved card has been removed from Stripe and your account.');
        $this->redirect('/account#payment-methods');
    }

    public function updateProfile(): void
    {
        $user = $this->requireUser();
        $first = trim((string) $this->input('first_name', ''));
        $last = trim((string) $this->input('last_name', ''));
        $phone = trim((string) $this->input('phone', ''));
        $dob = trim((string) $this->input('date_of_birth', ''));
        $nationality = trim((string) $this->input('nationality', ''));
        $address = trim((string) $this->input('address', ''));
        $v = new Validator();
        $v->personName('first_name', $first, 'First name');
        $v->personName('last_name', $last, 'Last name');
        if ($phone !== '') {
            $v->phone('phone', $phone);
        }
        if ($dob !== '') {
            $v->date('date_of_birth', $dob, 'Date of birth');
        }
        if ($v->fails()) {
            flash('error', $v->firstError() ?? 'Please check your details.');
            $this->redirect('/account');
        }
        $data = [
            'first_name' => $first, 'last_name' => $last,
            'phone' => $phone !== '' ? $phone : null,
            'date_of_birth' => $dob !== '' ? $dob : null,
            'nationality' => $nationality !== '' ? $nationality : null,
            'address' => $address !== '' ? $address : null,
            'marketing_consent' => $this->input('marketing_consent') ? 1 : 0,
        ];
        User::update((int) $user['id'], $data);
        $_SESSION['user_name'] = $first . ' ' . $last;
        Audit::log('account.profile_updated', 'user', (int) $user['id'], null, ['fields' => array_keys($data)]);
        flash('success', 'Your profile has been updated.');
        $this->redirect('/account');
    }

    public function updatePassword(): void
    {
        $user = $this->requireUser();
        $current = (string) $this->input('current_password', '');
        $new = (string) $this->input('password', '');
        $confirm = (string) $this->input('password_confirm', '');
        if (!password_verify($current, $user['password_hash'])) {
            flash('error', 'Your current password is incorrect.');
            $this->redirect('/account#security');
        }
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            flash('error', 'New password must be at least 8 characters and include a letter and a number.');
            $this->redirect('/account#security');
        }
        if ($new !== $confirm) {
            flash('error', 'The new passwords do not match.');
            $this->redirect('/account#security');
        }
        Database::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [(int) $user['id']]);
        Audit::log('account.password_changed', 'user', (int) $user['id']);
        flash('success', 'Your password has been changed.');
        $this->redirect('/account#security');
    }
}
