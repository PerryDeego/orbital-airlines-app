<?php
/**
 * Route table. Loaded by public/index.php; $router is an App\Core\Router instance.
 *
 * @var App\Core\Router $router
 */

use App\Controllers\Admin\AuditController;
use App\Controllers\Admin\BookingAdminController;
use App\Controllers\Admin\CustomerController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\FlightManageController;
use App\Controllers\Admin\PricingController;
use App\Controllers\AuthController;
use App\Controllers\BookingController;
use App\Controllers\CheckInController;
use App\Controllers\FlightController;
use App\Controllers\FlightStatusController;
use App\Controllers\HomeController;
use App\Controllers\ManageBookingController;

/* ---------------------------------------------------------------- Public */
$router->get('/', HomeController::class . '@index');
$router->post('/currency', HomeController::class . '@currency');
$router->get('/api/airports', HomeController::class . '@apiAirports');
$router->get('/api/config', HomeController::class . '@apiConfig');

$router->get('/flights/search', FlightController::class . '@search');
$router->get('/flight-status', FlightStatusController::class . '@index');

/* ---------------------------------------------------------------- Booking checkout */
$router->post('/booking/select', BookingController::class . '@select');
$router->get('/booking/options', BookingController::class . '@options');
$router->post('/booking/hold', BookingController::class . '@hold');
$router->get('/booking/passengers', BookingController::class . '@passengers');
$router->post('/booking/passengers', BookingController::class . '@savePassengers');
$router->get('/booking/payment', BookingController::class . '@payment');
$router->post('/booking/stripe/prepare', BookingController::class . '@prepareStripeIntent');
$router->post('/booking/pay', BookingController::class . '@pay');
$router->post('/booking/abandon', BookingController::class . '@abandon');
$router->post('/api/promo', BookingController::class . '@apiPromo');
$router->get('/booking/confirmation/{pnr}', BookingController::class . '@confirmation');
$router->get('/booking/{pnr}/calendar.ics', BookingController::class . '@calendar');

/* ---------------------------------------------------------------- Manage My Booking (PNR + last name) */
$router->get('/manage', ManageBookingController::class . '@index');
$router->post('/manage/lookup', ManageBookingController::class . '@lookup');
$router->get('/manage/{pnr}', ManageBookingController::class . '@show');
$router->get('/manage/{pnr}/change', ManageBookingController::class . '@changeForm');
$router->post('/manage/{pnr}/change', ManageBookingController::class . '@changeSubmit');
$router->get('/manage/{pnr}/cancel', ManageBookingController::class . '@cancelForm');
$router->post('/manage/{pnr}/cancel', ManageBookingController::class . '@cancelSubmit');
$router->get('/manage/{pnr}/checkin', CheckInController::class . '@form');
$router->post('/manage/{pnr}/checkin', CheckInController::class . '@submit');
$router->get('/manage/{pnr}/boarding-passes', CheckInController::class . '@boardingPasses');
$router->post('/manage/{pnr}/boarding-passes/email', CheckInController::class . '@emailPasses');

/* ---------------------------------------------------------------- Authentication & account */
$router->get('/login', AuthController::class . '@loginForm', ['guest']);
$router->post('/login', AuthController::class . '@login', ['guest']);
$router->get('/forgot-password', AuthController::class . '@forgotPasswordForm', ['guest']);
$router->post('/forgot-password', AuthController::class . '@forgotPassword', ['guest']);
$router->get('/reset-password/{token}', AuthController::class . '@resetPasswordForm', ['guest']);
$router->post('/reset-password/{token}', AuthController::class . '@resetPassword', ['guest']);
$router->get('/reset-success', AuthController::class . '@resetSuccess', ['guest']);
$router->get('/register', AuthController::class . '@registerForm', ['guest']);
$router->post('/register', AuthController::class . '@register', ['guest']);
$router->post('/logout', AuthController::class . '@logout', ['auth']);
$router->get('/account', AuthController::class . '@account', ['auth']);
$router->post('/account/profile', AuthController::class . '@updateProfile', ['auth']);
$router->post('/account/passport/delete', AuthController::class . '@deleteSavedPassport', ['auth']);
$router->post('/account/payment-methods/{paymentMethodId}/delete', AuthController::class . '@deleteSavedPaymentMethod', ['auth']);
$router->post('/account/password', AuthController::class . '@updatePassword', ['auth']);

/* ---------------------------------------------------------------- Admin: authentication */
$router->get('/admin/login', AuthController::class . '@adminLoginForm', ['guest']);
$router->post('/admin/login', AuthController::class . '@adminLogin', ['guest']);

/* ---------------------------------------------------------------- Admin: dashboard (all staff) */
$router->get('/admin', DashboardController::class . '@index', ['role:admin,revenue_manager,support']);

/* ---------------------------------------------------------------- Admin: flight / route / aircraft management (admin) */
$router->get('/admin/flights', FlightManageController::class . '@index', ['role:admin']);
$router->get('/admin/flights/create', FlightManageController::class . '@create', ['role:admin']);
$router->post('/admin/flights', FlightManageController::class . '@store', ['role:admin']);
$router->get('/admin/flights/{id}/edit', FlightManageController::class . '@edit', ['role:admin']);
$router->post('/admin/flights/{id}', FlightManageController::class . '@update', ['role:admin']);
$router->post('/admin/flights/{id}/status', FlightManageController::class . '@updateStatus', ['role:admin']);
$router->post('/admin/flights/{id}/delete', FlightManageController::class . '@destroy', ['role:admin']);

$router->get('/admin/routes', FlightManageController::class . '@routes', ['role:admin']);
$router->post('/admin/routes', FlightManageController::class . '@storeRoute', ['role:admin']);
$router->post('/admin/routes/{id}', FlightManageController::class . '@updateRoute', ['role:admin']);
$router->post('/admin/routes/{id}/toggle', FlightManageController::class . '@toggleRoute', ['role:admin']);
$router->post('/admin/routes/{id}/delete', FlightManageController::class . '@destroyRoute', ['role:admin']);

$router->get('/admin/aircraft', FlightManageController::class . '@aircraft', ['role:admin']);
$router->post('/admin/aircraft', FlightManageController::class . '@storeAircraft', ['role:admin']);
$router->post('/admin/aircraft/{id}', FlightManageController::class . '@updateAircraft', ['role:admin']);
$router->post('/admin/aircraft/{id}/toggle', FlightManageController::class . '@toggleAircraft', ['role:admin']);

/* ---------------------------------------------------------------- Admin: pricing & revenue (admin + revenue manager) */
$router->get('/admin/pricing', PricingController::class . '@index', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/fares/{id}', PricingController::class . '@updateFamily', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/ancillaries/{id}', PricingController::class . '@updateAncillary', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/taxes', PricingController::class . '@storeTax', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/taxes/{id}', PricingController::class . '@updateTax', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/taxes/{id}/delete', PricingController::class . '@destroyTax', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/promos', PricingController::class . '@storePromo', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/promos/{id}', PricingController::class . '@updatePromo', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/promos/{id}/delete', PricingController::class . '@destroyPromo', ['role:admin,revenue_manager']);
$router->post('/admin/pricing/settings', PricingController::class . '@updateSettings', ['role:admin,revenue_manager']);

/* ---------------------------------------------------------------- Admin: bookings, refunds & customers (admin + support) */
$router->get('/admin/bookings', BookingAdminController::class . '@index', ['role:admin,support']);
$router->get('/admin/bookings/{id}', BookingAdminController::class . '@show', ['role:admin,support']);
$router->post('/admin/bookings/{id}/cancel', BookingAdminController::class . '@cancel', ['role:admin,support']);
$router->post('/admin/bookings/{id}/resend', BookingAdminController::class . '@resend', ['role:admin,support']);
$router->get('/admin/refunds', BookingAdminController::class . '@refunds', ['role:admin,support']);
$router->post('/admin/refunds/{id}/process', BookingAdminController::class . '@processRefund', ['role:admin,support']);

$router->get('/admin/customers', CustomerController::class . '@index', ['role:admin,support']);
$router->get('/admin/customers/{id}', CustomerController::class . '@show', ['role:admin,support']);
$router->post('/admin/customers/{id}/toggle', CustomerController::class . '@toggle', ['role:admin,support']);

/* ---------------------------------------------------------------- Admin: immutable audit log (admin) */
$router->get('/admin/audit', AuditController::class . '@index', ['role:admin']);
