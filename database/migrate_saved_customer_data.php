<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
require APP_ROOT . '/app/Core/bootstrap.php';

use App\Core\Database;

$pdo = Database::pdo();
$hasCustomerId = $pdo->query("SHOW COLUMNS FROM users LIKE 'stripe_customer_id'")->fetch() !== false;
if (!$hasCustomerId) {
    $pdo->exec('ALTER TABLE users ADD stripe_customer_id VARCHAR(255) DEFAULT NULL, ADD UNIQUE KEY uq_users_stripe_customer (stripe_customer_id)');
}

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS saved_travel_documents (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id INT UNSIGNED NOT NULL,
        first_name VARCHAR(60) NOT NULL,
        last_name VARCHAR(60) NOT NULL,
        date_of_birth DATE DEFAULT NULL,
        nationality VARCHAR(80) DEFAULT NULL,
        passport_ciphertext TEXT NOT NULL,
        passport_iv VARCHAR(32) NOT NULL,
        passport_tag VARCHAR(32) NOT NULL,
        passport_last4 CHAR(4) NOT NULL,
        passport_expiry DATE NOT NULL,
        passport_country VARCHAR(80) NOT NULL,
        consented_at DATETIME NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_saved_document_user (user_id),
        KEY idx_saved_document_expiry (passport_expiry),
        CONSTRAINT fk_saved_document_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS saved_payment_methods (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id INT UNSIGNED NOT NULL,
        stripe_payment_method_id VARCHAR(255) NOT NULL,
        card_brand VARCHAR(20) NOT NULL,
        card_last4 CHAR(4) NOT NULL,
        exp_month TINYINT UNSIGNED NOT NULL,
        exp_year SMALLINT UNSIGNED NOT NULL,
        consented_at DATETIME NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_saved_payment_method (stripe_payment_method_id),
        KEY idx_saved_payment_user_expiry (user_id, exp_year, exp_month),
        CONSTRAINT fk_saved_payment_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

echo "Saved customer passport and payment method tables are ready.\n";
