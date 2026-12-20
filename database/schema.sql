-- =====================================================================
-- Orbital Airlines — Global Airline Web & Booking Platform
-- Schema (MySQL 5.7+ / MariaDB 10.2+, InnoDB, utf8mb4)
-- =====================================================================
CREATE DATABASE IF NOT EXISTS `orbital_airlines` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `orbital_airlines`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `saved_payment_methods`;
DROP TABLE IF EXISTS `saved_travel_documents`;
DROP TABLE IF EXISTS `boarding_passes`;
DROP TABLE IF EXISTS `refunds`;
DROP TABLE IF EXISTS `tickets`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `booking_ancillaries`;
DROP TABLE IF EXISTS `booking_seats`;
DROP TABLE IF EXISTS `flight_seats`;
DROP TABLE IF EXISTS `booking_passengers`;
DROP TABLE IF EXISTS `booking_segments`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `promo_codes`;
DROP TABLE IF EXISTS `ancillaries`;
DROP TABLE IF EXISTS `fare_families`;
DROP TABLE IF EXISTS `flights`;
DROP TABLE IF EXISTS `routes`;
DROP TABLE IF EXISTS `aircraft_cabins`;
DROP TABLE IF EXISTS `aircraft`;
DROP TABLE IF EXISTS `airports`;
DROP TABLE IF EXISTS `taxes`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `password_reset_tokens`;
DROP TABLE IF EXISTS `flight_disruption_notifications`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Reference data
-- ---------------------------------------------------------------------
CREATE TABLE `airports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `iata` CHAR(3) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `city` VARCHAR(80) NOT NULL,
  `country` VARCHAR(80) NOT NULL,
  `country_code` CHAR(2) NOT NULL,
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'UTC',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_airports_iata` (`iata`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `aircraft` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `manufacturer` VARCHAR(60) NOT NULL DEFAULT '',
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `exit_rows` VARCHAR(255) NOT NULL DEFAULT '',
  `extra_legroom_rows` VARCHAR(255) NOT NULL DEFAULT '',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aircraft_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `aircraft_cabins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `aircraft_id` INT UNSIGNED NOT NULL,
  `cabin_class` ENUM('economy','premium','business','first') NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `start_row` SMALLINT UNSIGNED NOT NULL,
  `end_row` SMALLINT UNSIGNED NOT NULL,
  `columns` VARCHAR(20) NOT NULL COMMENT 'Seat letters per side of aisle, e.g. ABC-DEF or AB-CD',
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_cabins_aircraft` (`aircraft_id`),
  CONSTRAINT `fk_cabins_aircraft` FOREIGN KEY (`aircraft_id`) REFERENCES `aircraft` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `routes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `origin_id` INT UNSIGNED NOT NULL,
  `destination_id` INT UNSIGNED NOT NULL,
  `distance_km` INT UNSIGNED NOT NULL DEFAULT 0,
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  `is_international` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_route_pair` (`origin_id`,`destination_id`),
  KEY `idx_routes_dest` (`destination_id`),
  CONSTRAINT `fk_routes_origin` FOREIGN KEY (`origin_id`) REFERENCES `airports` (`id`),
  CONSTRAINT `fk_routes_destination` FOREIGN KEY (`destination_id`) REFERENCES `airports` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fare_families` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `cabin_class` ENUM('economy','premium','business','first') NOT NULL DEFAULT 'economy',
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `price_multiplier` DECIMAL(5,2) NOT NULL DEFAULT 1.00,
  `hand_baggage_kg` SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  `checked_baggage_kg` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `checked_baggage_pieces` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `seat_selection_included` TINYINT(1) NOT NULL DEFAULT 0,
  `lounge_included` TINYINT(1) NOT NULL DEFAULT 0,
  `refundable` TINYINT(1) NOT NULL DEFAULT 0,
  `refund_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `change_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fare_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ancillaries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `category` ENUM('baggage','meal','lounge','insurance','priority') NOT NULL DEFAULT 'baggage',
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `unit_label` VARCHAR(40) NOT NULL DEFAULT 'per booking',
  `max_qty` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ancillary_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `taxes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `jurisdiction` VARCHAR(40) NOT NULL DEFAULT 'GLOBAL',
  `type` ENUM('percent','fixed') NOT NULL DEFAULT 'fixed',
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `applies_to` ENUM('all','international','domestic') NOT NULL DEFAULT 'all',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tax_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `settings` (
  `name` VARCHAR(60) NOT NULL,
  `value` VARCHAR(1000) NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Users (passengers, support agents, administrators, revenue managers)
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `first_name` VARCHAR(60) NOT NULL,
  `last_name` VARCHAR(60) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `date_of_birth` DATE DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `nationality` VARCHAR(80) DEFAULT NULL,
  `loyalty_points` INT UNSIGNED NOT NULL DEFAULT 0,
  `loyalty_tier` ENUM('member','silver','gold','platinum') NOT NULL DEFAULT 'member',
  `role` ENUM('passenger','support','admin','revenue_manager') NOT NULL DEFAULT 'passenger',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `marketing_consent` TINYINT(1) NOT NULL DEFAULT 0,
  `stripe_customer_id` VARCHAR(255) DEFAULT NULL,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_stripe_customer` (`stripe_customer_id`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_reset_tokens` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_reset_token_hash` (`token_hash`),
  KEY `idx_password_reset_user` (`user_id`),
  KEY `idx_password_reset_expiry` (`expires_at`),
  CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `saved_travel_documents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `first_name` VARCHAR(60) NOT NULL,
  `last_name` VARCHAR(60) NOT NULL,
  `date_of_birth` DATE DEFAULT NULL,
  `nationality` VARCHAR(80) DEFAULT NULL,
  `passport_ciphertext` TEXT NOT NULL,
  `passport_iv` VARCHAR(32) NOT NULL,
  `passport_tag` VARCHAR(32) NOT NULL,
  `passport_last4` CHAR(4) NOT NULL,
  `passport_expiry` DATE NOT NULL,
  `passport_country` VARCHAR(80) NOT NULL,
  `consented_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_saved_document_user` (`user_id`),
  KEY `idx_saved_document_expiry` (`passport_expiry`),
  CONSTRAINT `fk_saved_document_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `saved_payment_methods` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `stripe_payment_method_id` VARCHAR(255) NOT NULL,
  `card_brand` VARCHAR(20) NOT NULL,
  `card_last4` CHAR(4) NOT NULL,
  `exp_month` TINYINT UNSIGNED NOT NULL,
  `exp_year` SMALLINT UNSIGNED NOT NULL,
  `consented_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_saved_payment_method` (`stripe_payment_method_id`),
  KEY `idx_saved_payment_user_expiry` (`user_id`, `exp_year`, `exp_month`),
  CONSTRAINT `fk_saved_payment_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Flights & seat inventory
-- ---------------------------------------------------------------------
CREATE TABLE `flights` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `flight_no` VARCHAR(10) NOT NULL,
  `airline_name` VARCHAR(60) NOT NULL DEFAULT 'Orbital Airlines',
  `route_id` INT UNSIGNED NOT NULL,
  `aircraft_id` INT UNSIGNED NOT NULL,
  `departure_at` DATETIME NOT NULL,
  `arrival_at` DATETIME NOT NULL,
  `base_fare` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('scheduled','delayed','boarding','departed','arrived','cancelled') NOT NULL DEFAULT 'scheduled',
  `delay_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `gate` VARCHAR(10) DEFAULT NULL,
  `terminal` VARCHAR(10) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_flight_no_departure` (`flight_no`,`departure_at`),
  KEY `idx_flights_route_departure` (`route_id`,`departure_at`),
  KEY `idx_flights_departure` (`departure_at`),
  KEY `idx_flights_aircraft` (`aircraft_id`),
  CONSTRAINT `fk_flights_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`),
  CONSTRAINT `fk_flights_aircraft` FOREIGN KEY (`aircraft_id`) REFERENCES `aircraft` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Bookings
-- ---------------------------------------------------------------------
CREATE TABLE `promo_codes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `description` VARCHAR(160) NOT NULL DEFAULT '',
  `discount_type` ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  `discount_value` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `max_discount` DECIMAL(10,2) DEFAULT NULL,
  `min_spend` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `valid_from` DATETIME DEFAULT NULL,
  `valid_until` DATETIME DEFAULT NULL,
  `usage_limit` INT UNSIGNED DEFAULT NULL,
  `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_promo_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pnr` CHAR(6) NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `trip_type` ENUM('oneway','roundtrip','multicity') NOT NULL DEFAULT 'oneway',
  `cabin_class` ENUM('economy','premium','business','first') NOT NULL DEFAULT 'economy',
  `status` ENUM('pending_payment','confirmed','checked_in','cancelled','refunded','completed') NOT NULL DEFAULT 'pending_payment',
  `contact_email` VARCHAR(120) NOT NULL,
  `contact_phone` VARCHAR(30) NOT NULL DEFAULT '',
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `exchange_rate` DECIMAL(12,6) NOT NULL DEFAULT 1.000000,
  `promo_code` VARCHAR(30) DEFAULT NULL,
  `promo_code_id` INT UNSIGNED DEFAULT NULL,
  `fare_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `taxes_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `seats_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `ancillaries_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `fees_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `grand_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_status` ENUM('unpaid','paid','partially_refunded','refunded') NOT NULL DEFAULT 'unpaid',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `confirmed_at` DATETIME DEFAULT NULL,
  `cancelled_at` DATETIME DEFAULT NULL,
  `refunded_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_booking_pnr` (`pnr`),
  KEY `idx_booking_user` (`user_id`),
  KEY `idx_booking_email` (`contact_email`),
  KEY `idx_booking_status` (`status`),
  KEY `idx_booking_promo` (`promo_code_id`),
  CONSTRAINT `fk_booking_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_booking_promo` FOREIGN KEY (`promo_code_id`) REFERENCES `promo_codes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `flight_disruption_notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `flight_id` INT UNSIGNED NOT NULL,
  `booking_id` INT UNSIGNED NOT NULL,
  `event_key` CHAR(64) NOT NULL,
  `sent_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_disruption_notification` (`flight_id`,`booking_id`,`event_key`),
  KEY `idx_disruption_booking` (`booking_id`),
  CONSTRAINT `fk_disruption_notification_flight` FOREIGN KEY (`flight_id`) REFERENCES `flights` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_disruption_notification_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `booking_segments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `flight_id` INT UNSIGNED NOT NULL,
  `fare_family_id` INT UNSIGNED NOT NULL,
  `leg_index` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `fare_per_adult` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `fare_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `taxes_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `checked_baggage_kg` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_segment_booking` (`booking_id`),
  KEY `idx_segment_flight` (`flight_id`),
  KEY `idx_segment_fare` (`fare_family_id`),
  CONSTRAINT `fk_segment_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_segment_flight` FOREIGN KEY (`flight_id`) REFERENCES `flights` (`id`),
  CONSTRAINT `fk_segment_fare` FOREIGN KEY (`fare_family_id`) REFERENCES `fare_families` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `booking_passengers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `passenger_type` ENUM('adult','child','infant') NOT NULL DEFAULT 'adult',
  `title` VARCHAR(10) NOT NULL DEFAULT 'Mr',
  `first_name` VARCHAR(60) NOT NULL,
  `last_name` VARCHAR(60) NOT NULL,
  `date_of_birth` DATE NOT NULL,
  `nationality` VARCHAR(80) DEFAULT NULL,
  `passport_number` VARCHAR(30) DEFAULT NULL,
  `passport_expiry` DATE DEFAULT NULL,
  `passport_country` VARCHAR(80) DEFAULT NULL,
  `meal_preference` VARCHAR(30) DEFAULT NULL,
  `ff_number` VARCHAR(30) DEFAULT NULL,
  `apis_address` VARCHAR(160) DEFAULT NULL COMMENT 'APIS address of stay / destination address collected at check-in',
  `checked_in_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_passenger_booking` (`booking_id`),
  KEY `idx_passenger_name` (`last_name`),
  CONSTRAINT `fk_passenger_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `flight_seats` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `flight_id` INT UNSIGNED NOT NULL,
  `seat_number` VARCHAR(5) NOT NULL,
  `cabin_class` ENUM('economy','premium','business','first') NOT NULL DEFAULT 'economy',
  `seat_type` ENUM('standard','extra_legroom','exit_row','restricted') NOT NULL DEFAULT 'standard',
  `status` ENUM('available','held','occupied','blocked') NOT NULL DEFAULT 'available',
  `hold_token` VARCHAR(64) DEFAULT NULL,
  `hold_expires_at` DATETIME DEFAULT NULL,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `passenger_id` INT UNSIGNED DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_flight_seat` (`flight_id`,`seat_number`),
  KEY `idx_seat_flight_status` (`flight_id`,`status`),
  KEY `idx_seat_hold` (`status`,`hold_expires_at`),
  KEY `idx_seat_booking` (`booking_id`),
  CONSTRAINT `fk_seat_flight` FOREIGN KEY (`flight_id`) REFERENCES `flights` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_seat_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_seat_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `booking_passengers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `booking_seats` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `passenger_id` INT UNSIGNED NOT NULL,
  `segment_id` INT UNSIGNED NOT NULL,
  `flight_id` INT UNSIGNED NOT NULL,
  `seat_number` VARCHAR(5) NOT NULL,
  `seat_type` ENUM('standard','extra_legroom','exit_row','restricted') NOT NULL DEFAULT 'standard',
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_booking_segment_seat` (`segment_id`,`seat_number`),
  KEY `idx_bseat_booking` (`booking_id`),
  KEY `idx_bseat_passenger` (`passenger_id`),
  KEY `idx_bseat_segment` (`segment_id`),
  CONSTRAINT `fk_bseat_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bseat_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `booking_passengers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bseat_segment` FOREIGN KEY (`segment_id`) REFERENCES `booking_segments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `booking_ancillaries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `ancillary_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `quantity` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `total_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_banc_booking` (`booking_id`),
  KEY `idx_banc_ancillary` (`ancillary_id`),
  CONSTRAINT `fk_banc_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_banc_ancillary` FOREIGN KEY (`ancillary_id`) REFERENCES `ancillaries` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `method` ENUM('card','wallet','points') NOT NULL DEFAULT 'card',
  `status` ENUM('captured','refunded','failed') NOT NULL DEFAULT 'captured',
  `card_brand` VARCHAR(20) DEFAULT NULL,
  `card_last4` CHAR(4) DEFAULT NULL,
  `transaction_ref` VARCHAR(64) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payment_booking` (`booking_id`),
  CONSTRAINT `fk_payment_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tickets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `passenger_id` INT UNSIGNED NOT NULL,
  `segment_id` INT UNSIGNED NOT NULL,
  `ticket_number` CHAR(13) NOT NULL,
  `status` ENUM('issued','void','refunded','lifted') NOT NULL DEFAULT 'issued',
  `issued_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_number` (`ticket_number`),
  KEY `idx_ticket_booking` (`booking_id`),
  KEY `idx_ticket_passenger` (`passenger_id`),
  KEY `idx_ticket_segment` (`segment_id`),
  CONSTRAINT `fk_ticket_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ticket_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `booking_passengers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ticket_segment` FOREIGN KEY (`segment_id`) REFERENCES `booking_segments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `refunds` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `method` ENUM('original','voucher') NOT NULL DEFAULT 'original',
  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `rule_applied` VARCHAR(160) NOT NULL DEFAULT '',
  `status` ENUM('pending','approved','rejected','processed') NOT NULL DEFAULT 'pending',
  `requested_by_email` VARCHAR(120) NOT NULL DEFAULT '',
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `processed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_refund_booking` (`booking_id`),
  KEY `idx_refund_status` (`status`),
  CONSTRAINT `fk_refund_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_refund_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `boarding_passes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `passenger_id` INT UNSIGNED NOT NULL,
  `segment_id` INT UNSIGNED NOT NULL,
  `flight_id` INT UNSIGNED NOT NULL,
  `seat_number` VARCHAR(5) NOT NULL DEFAULT '',
  `barcode` VARCHAR(160) NOT NULL,
  `sequence_no` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `boarding_group` VARCHAR(10) NOT NULL DEFAULT 'Zone 4',
  `issued_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pass_segment` (`passenger_id`,`segment_id`),
  KEY `idx_pass_booking` (`booking_id`),
  CONSTRAINT `fk_bpass_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bpass_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `booking_passengers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bpass_segment` FOREIGN KEY (`segment_id`) REFERENCES `booking_segments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Immutable audit log (FR-6.3): UPDATE and DELETE are rejected by triggers
-- ---------------------------------------------------------------------
CREATE TABLE `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `actor_email` VARCHAR(120) NOT NULL DEFAULT 'system',
  `actor_role` VARCHAR(30) NOT NULL DEFAULT 'system',
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(40) NOT NULL DEFAULT '',
  `entity_id` VARCHAR(60) NOT NULL DEFAULT '',
  `before_json` MEDIUMTEXT DEFAULT NULL,
  `after_json` MEDIUMTEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_actor` (`actor_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER `audit_logs_no_update` BEFORE UPDATE ON `audit_logs` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
CREATE TRIGGER `audit_logs_no_delete` BEFORE DELETE ON `audit_logs` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
