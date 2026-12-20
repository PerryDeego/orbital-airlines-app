<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
require dirname(__DIR__) . '/app/Core/bootstrap.php';

use App\Services\BookingService;

$cases = [
    ['standard fee for all passengers', BookingService::changeFeeCents(25.00, 3, false), 7500],
    ['cancelled flight waives the change fee', BookingService::changeFeeCents(25.00, 3, true), 0],
    ['negative passenger count cannot create a negative fee', BookingService::changeFeeCents(25.00, -1, false), 0],
];

$failures = 0;
foreach ($cases as [$name, $actual, $expected]) {
    if ($actual === $expected) {
        echo "PASS {$name}\n";
    } else {
        $failures++;
        echo "FAIL {$name}: expected {$expected}, got {$actual}\n";
    }
}

exit($failures === 0 ? 0 : 1);
