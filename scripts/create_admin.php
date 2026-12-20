<?php
declare(strict_types=1);

// Run only from the command line: php scripts/create_admin.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}
require_once __DIR__ . '/../config/database.php';

echo "RemoWork administrator setup\n";
echo "This script creates an admin account; it does not expose public admin registration.\n";
$name = trim((string)readline('Administrator full name: '));
$email = strtolower(trim((string)readline('Administrator email: ')));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "A valid name and email are required.\n");
    exit(1);
}
echo "Administrator password (input may be visible in terminal): ";
$password = trim((string)readline());
if (strlen($password) < 12) {
    fwrite(STDERR, "\nUse a password of at least 12 characters.\n");
    exit(1);
}
try {
    $pdo = db();
    $stmt = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role,status,email_verified_at) VALUES (?,?,?,'admin','active',NOW())");
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    echo "\nAdministrator created successfully. Log in at /admin/index.php\n";
} catch (PDOException $ex) {
    fwrite(STDERR, "\nCould not create administrator. The email may already exist or the database may be unavailable.\n");
    error_log($ex->getMessage());
    exit(1);
}
