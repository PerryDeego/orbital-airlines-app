##WELCOME TO THIS PHP PROJECT FOR WEB SYSTEMS##


orbital-airline-app/
├── app/
│   ├── Controllers/
│   │   ├── Admin/                # Admin-only logic
│   │   │   ├── DashboardController.php
│   │   │   └── FlightManageController.php
│   │   ├── FlightController.php  # Passenger-facing logic
│   │   └── BookingController.php
│   ├── Models/                   # SHARED between Passenger & Admin
│   │   ├── Flight.php
│   │   ├── Booking.php
│   │   └── User.php
│   ├── Middleware/               # Security & Role checks
│   │   └── AuthMiddleware.php
│   └── Views/
│       ├── admin/                # Admin HTML templates & layouts
│       │   ├── layouts/main.php
│       │   └── flights/create.php
│       └── passenger/            # Public HTML templates & layouts
│           ├── layouts/main.php
│           └── flights/search.php


Ensure • Site relies heavily on instant browser calculations—toggling between one-way and round-trip forms, adding passenger counts, clicking seats on an aircraft cabin map, and recalculating ticket + baggage totals in real time. 
---
---


Software Requirements Specification (SRS) template structured around IEEE 830 standards for an international airline web platform.
Software Requirements Specification (SRS): Global Airline Web Platform

Software Requirements Specification (SRS)

Project: Global Airline Web & Booking Platform
Version: 1.0
Standard: IEEE 830 / ISO/IEC/IEEE 29148

1. Introduction


1.1 Purpose

This document defines the functional and non-functional requirements for the Global Airline Web Platform. It serves as the primary technical reference for software architects, frontend/backend developers, QA engineers, and airline stakeholders.

1.2 Scope

The system is a web-based Passenger Service System (PSS) frontend and administrative portal. It enables international passengers to search for flights, purchase tickets, manage bookings, and check in online, while allowing airline personnel to manage flight schedules, dynamic pricing, and seat inventory.

1.3 Definitions & Acronyms

• APIS: Advance Passenger Information System (passport/visa border data).
• GDS: Global Distribution System (e.g., Amadeus, Sabre, Travelport).
• IATA: International Air Transport Association.
• NDC: New Distribution Capability (XML-based data transmission standard).
• PCI-DSS: Payment Card Industry Data Security Standard.
• PNR: Passenger Name Record (unique 6-character booking reference).
• PSS: Passenger Service System.

2. Overall Description


2.1 User Classes and Characteristics

1. Guest Passengers: Unauthenticated users searching schedules, checking flight statuses, and booking flights.
2. Registered / Loyalty Members: Authenticated users with stored profiles, saved payment methods, and frequent flyer balances.
3. Customer Support Agents: Internal staff authorized to modify bookings, process manual refunds, and waive fees.
4. Airline Administrators / Revenue Managers: Internal staff authorized to configure routes, aircraft seat maps, fare rules, and promotional codes.

2.2 External Interfaces

• Core PSS / GDS: Real-time inventory, fare calculation, and PNR synchronization via REST/SOAP or IATA NDC APIs.
• Payment Gateways: Multi-currency payment processing supporting 3D Secure 2.0.
• Government Border Systems: Automated transmission of APIS data prior to international departures.
• Notification Services: Automated SMTP (email) and SMS gateways for e-tickets and flight disruption alerts.

3. Specific Functional Requirements


3.1 Flight Search & Discovery (FR-1)

• FR-1.1: The system shall allow users to search for one-way, round-trip, and multi-city itineraries using IATA airport codes, city names, or countries.
• FR-1.2: The system shall support filtering search results by departure/arrival times, number of stops, cabin class, and price range.
• FR-1.3: The system shall display a flexible date matrix showing lowest available fares +/- 3 days from the requested travel date.
• FR-1.4: The system shall automatically detect user geolocation to set default language and display prices in local currency, while allowing manual overrides.

3.2 Booking, Fares & Ancillaries (FR-2)

• FR-2.1: The system shall present fare families (e.g., Economy Light, Economy Flex, Business, First) with explicit comparisons of baggage allowances, refundability, and change fees.
• FR-2.2: The system shall lock selected seat inventory for a configurable session timeout (e.g., 15 minutes) during the checkout flow to prevent race conditions.
• FR-2.3: The system shall render an interactive, aircraft-specific seat map showing available, occupied, extra-legroom, and restricted (exit row) seats.
• FR-2.4: The system shall allow passengers to add ancillary services (extra checked bags, special meals, lounge access, travel insurance) prior to payment.

3.3 Checkout, Payments & Ticketing (FR-3)

• FR-3.1: The system shall validate passenger details (full name matching passport, date of birth, contact information) against IATA formatting rules.
• FR-3.2: The system shall process payments via global credit/debit cards, digital wallets, and loyalty points/miles.
• FR-3.3: Upon payment authorization, the system shall commit the PNR to the core PSS and generate a 13-digit e-ticket number.
• FR-3.4: The system shall immediately dispatch a booking confirmation email containing the PNR, e-ticket receipt, and calendar invite.

3.4 Manage My Booking (FR-4)

• FR-4.1: Users shall retrieve active reservations using their 6-character PNR and passenger last name.
• FR-4.2: Users shall be permitted to modify flight dates/times or upgrade cabin classes, automatically calculating fare differences and applicable change fees.
• FR-4.3: Users shall be able to cancel eligible bookings and receive automated refunds to the original payment method or instant travel vouchers based on fare rules.

3.5 Online Check-In & Flight Operations (FR-5)

• FR-5.1: Online check-in shall open automatically 24 to 48 hours before scheduled departure and close 60 to 90 minutes prior to departure.
• FR-5.2: For international routes, the system shall mandate entry of APIS data (passport number, expiration date, nationality) before issuing a boarding pass.
• FR-5.3: The system shall generate mobile (Apple Wallet/Google Wallet), PDF, and printable boarding passes containing an IATA-compliant Aztec/QR barcode.
• FR-5.4: The system shall provide a public flight status tracker displaying real-time departure/arrival estimates, gate assignments, and delay/cancellation statuses.

3.6 Administrative & Back-Office Functions (FR-6)

• FR-6.1: Administrators shall be able to create, update, and deactivate flight routes, aircraft configurations, and seasonal schedules.
• FR-6.2: Revenue managers shall be able to configure dynamic pricing tiers, fuel surcharges, tax tables, and promo codes.
• FR-6.3: The system shall maintain an immutable audit log of all administrative actions, PNR modifications, and refund approvals.

4. Non-Functional Requirements


4.1 Performance & Scalability

• NFR-1.1: Flight search queries shall return results within 3.0 seconds under normal load (up to 5,000 concurrent users).
• NFR-1.2: The platform shall utilize auto-scaling cloud infrastructure to handle sudden traffic spikes (e.g., promotional flash sales) without degradation.

4.2 Availability & Reliability

• NFR-2.1: The booking engine and check-in services shall maintain 99.95% uptime (excluding scheduled maintenance windows).
• NFR-2.2: Database transactions for ticketing and payments must adhere to ACID properties to prevent duplicate charges or orphaned PNRs.

4.3 Security & Compliance

• NFR-3.1: All payment processing workflows must be PCI-DSS Level 1 compliant; raw credit card data shall not be stored on airline web servers.
• NFR-3.2: Personal Identifiable Information (PII) and passport records must be encrypted at rest (AES-256) and in transit (TLS 1.3).
• NFR-3.3: The platform must comply with GDPR, CCPA, and regional data privacy laws regarding user consent and data deletion requests.

4.4 Accessibility & Compatibility

• NFR-4.1: The public web interface shall conform to WCAG 2.1 Level AA accessibility standards (screen-reader compatibility, keyboard navigation).
• NFR-4.2: The application shall use responsive design compatible with current versions of Chrome, Safari, Firefox, and Edge across desktop and mobile viewports.

Key Considerations for Implementation

• State Management: Because airline inventory changes by the second, your backend architecture should rely on caching (e.g., Redis) for search read-queries while bypassing caches for final seat availability checks right before payment capture.
• Regulatory Variance: Tax engines and refund logic must be modular, as passenger rights vary sharply by jurisdiction (such as EU261 in Europe versus DOT rules in the United States).

## On-demand demo flight schedule

The demo catalog contains 24 airports, ten aircraft types, and 48 directed routes. The database installer seeds five demo departures per active route per day for its initial schedule. When a passenger searches, the app generates any missing flights and seat inventory only for that route and the requested date's flexible-date window. Existing databases with two daily patterns are expanded to four the first time a route/date is searched. No yearly bulk import or daily cron job is needed, and future travel dates can be searched without pre-generating every date in the database.

These are synthetic demo flights, not real airline schedules, fares, or availability. Newly activated routes need at least one active flight first so the app has a pattern to copy. The database grows only for route/date windows actually searched, rather than storing a full year's flights and seats for every route up front.

For an existing installation, run `php database/expand_demo_network.php` to add the new airports, aircraft, routes, and initial flight/seat patterns without reinstalling the database or removing existing bookings.

## Local environment setup

The app loads `.env` from the project root without overriding variables already supplied by Apache or the shell. Start with `.env.example`; the local `.env` is ignored by Git and blocked from direct web access. The defaults target the XAMPP MySQL setup (`orbital_airlines`, `root`, and a blank password); update them if your local database differs.

Set `ORBITAL_SMTP_HOST`, `ORBITAL_SMTP_USERNAME`, `ORBITAL_SMTP_PASSWORD`, and `ORBITAL_MAIL_FROM` to your SMTP provider's settings and verified sender address to deliver real email. Until configured, messages are written to the local outbox. Set both Stripe keys to matching test-mode values to enable Stripe payments. Keep all secrets in `.env`, not in source control.

`ORBITAL_DATA_KEY` must be a stable, base64-encoded 32-byte key. Generate one with `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'` and back it up securely; replacing it makes previously encrypted passports unreadable. `ORBITAL_APP_DEBUG` accepts `true` or `false`; disable it outside local development.

## Saved travel documents and Stripe test payments

The customer account can retain one passport for the account holder after the customer explicitly opts in during checkout. Passport numbers are encrypted with AES-256-GCM using a separate server-side key; the account shows only the final four characters. Expired passports are not prefilled and are cleared the next time the account or passenger form is accessed. Customers can remove the saved passport from their account.

`ORBITAL_DATA_KEY` is loaded from `.env`; keep it stable and backed up securely, since changing it makes previously encrypted passports unreadable.

Card payments use Stripe Elements and PaymentIntents in test mode. Card numbers and security codes are sent directly to Stripe; Orbital stores only Stripe identifiers, card brand, last four digits, expiry, and the customer's explicit save consent. Customers can select or remove saved cards from their account. Configure matching `ORBITAL_STRIPE_SECRET_KEY` (`sk_test_...`) and `ORBITAL_STRIPE_PUBLISHABLE_KEY` (`pk_test_...`) environment variables; never put live keys or secrets in source control. Until both test keys are configured, the existing simulated payment flow remains available and does not offer card retention.
Expired saved cards are excluded from checkout and detached from Stripe the next time the customer opens their account or checkout, provided Stripe is configured and reachable.

For an existing database, run `php database/migrate_saved_customer_data.php` once to add the Stripe customer reference and saved-document/payment-method tables without reinstalling or removing bookings.

