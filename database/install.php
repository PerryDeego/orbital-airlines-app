<?php
/**
 * Orbital Airlines installer.
 *
 *   php database/install.php
 *
 * Re-creates the `orbital_airlines` database from schema.sql, then seeds it.
 * Safe to re-run: all tables are dropped and rebuilt.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this installer from the command line: php database/install.php\n");
}

$config = require dirname(__DIR__) . '/config/config.php';
$db = $config['db'];

echo "Orbital Airlines installer\n";
echo "--------------------------\n";
echo "Connecting to MySQL at {$db['host']}:{$db['port']} as {$db['user']}...\n";

try {
    $pdo = new PDO(
        "mysql:host={$db['host']};port={$db['port']};charset={$db['charset']}",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    fwrite(STDERR, "Connection failed: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Make sure MySQL is running in XAMPP and credentials in config/config.php are correct.\n");
    exit(1);
}

$schema = file_get_contents(__DIR__ . '/schema.sql');
if ($schema === false) {
    fwrite(STDERR, "Unable to read schema.sql\n");
    exit(1);
}

try {
    $pdo->exec($schema);
    echo "Schema installed.\n";
    $pdo->exec("USE `{$db['name']}`");
    require __DIR__ . '/seed.php';
    $start = microtime(true);
    $summary = seed_database($pdo);
    printf("Seeded in %.1fs:\n", microtime(true) - $start);
    foreach ($summary as $key => $value) {
        printf("  %-18s %s\n", $key, is_scalar($value) ? (string) $value : json_encode($value));
    }
    echo "\nDemo accounts (email / password):\n";
    echo "  Admin             admin@orbitalairlines.test   / Admin@123!\n";
    echo "  Revenue manager   revenue@orbitalairlines.test / Revenue@123!\n";
    echo "  Support agent     support@orbitalairlines.test / Support@123!\n";
    echo "  Passenger         demo@orbital.test            / Demo@1234\n";
    echo "\nDone. Open the app at http://localhost/Orbital_Airline/orbital-airline-app/public/\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Installation failed: " . $e->getMessage() . "\n");
    exit(1);
}
