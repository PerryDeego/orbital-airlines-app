<?php
declare(strict_types=1);

$key = base64_encode(random_bytes(32));
putenv('ORBITAL_DATA_KEY=' . $key);
require dirname(__DIR__) . '/app/Core/bootstrap.php';

use App\Core\SensitiveData;

$failures = 0;
$assert = static function (bool $condition, string $name) use (&$failures): void {
    if ($condition) {
        echo "PASS {$name}\n";
        return;
    }
    $failures++;
    echo "FAIL {$name}\n";
};

$number = 'X12345678';
$encrypted = SensitiveData::encrypt($number);
$assert($encrypted['ciphertext'] !== $number, 'passport number is encrypted at rest');
$assert(SensitiveData::decrypt($encrypted['ciphertext'], $encrypted['iv'], $encrypted['tag']) === $number, 'encrypted passport number decrypts');

$tamperedTag = base64_encode(str_repeat("\0", 16));
$rejected = false;
try {
    SensitiveData::decrypt($encrypted['ciphertext'], $encrypted['iv'], $tamperedTag);
} catch (\RuntimeException) {
    $rejected = true;
}
$assert($rejected, 'tampered passport ciphertext is rejected');
$assert(SensitiveData::isConfigured(), 'valid encryption key enables passport retention');

exit($failures === 0 ? 0 : 1);
