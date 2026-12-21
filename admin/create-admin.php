<?php
// Create (or reset the password of) an admin user. CLI only.
// Usage: php create-admin.php <username> <password>

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

$username = trim((string)($argv[1] ?? ''));
$password = (string)($argv[2] ?? '');

if ($username === '' || strlen($username) > 120 || strlen($password) < 10) {
    fwrite(STDERR, "Usage: php create-admin.php <username> <password>\n");
    fwrite(STDERR, "Password must be at least 10 characters.\n");
    exit(1);
}

$configPath = dirname(__DIR__) . '/config.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "config.php is missing. Copy config.example.php to config.php and fill in the database values first.\n");
    exit(1);
}
$cfg = require $configPath;
if (!is_array($cfg)) {
    fwrite(STDERR, "config.php did not return an array.\n");
    exit(1);
}

$dsn = 'mysql:host=' . ($cfg['db_host'] ?? 'localhost')
    . ';dbname=' . ($cfg['db_name'] ?? '')
    . ';charset=utf8mb4';

try {
    $pdo = new PDO($dsn, (string)($cfg['db_user'] ?? ''), (string)($cfg['db_pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $stmt = $pdo->prepare(
        'INSERT INTO admin_users (username, password_hash)
         VALUES (:username, :password_hash)
         ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)'
    );
    $stmt->execute([
        ':username' => $username,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, 'Database error: check config.php values and make sure schema.sql is imported.' . PHP_EOL);
    exit(1);
}

echo 'Admin user "' . $username . '" is ready. Log in at admin/index.php.' . PHP_EOL;
