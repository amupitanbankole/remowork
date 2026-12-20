<?php
declare(strict_types=1);

// Run only from the command line: php scripts/create_admin.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}
require_once __DIR__ . '/../config/database.php';

function hidden_password_input(): string
{
    if (PHP_OS_FAMILY === 'Windows') {
        $command = 'powershell -NoProfile -Command "$s=Read-Host ''Administrator password'' -AsSecureString; $b=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); try {[Runtime.InteropServices.Marshal]::PtrToStringBSTR($b)} finally {[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b)}"';
        $value = shell_exec($command);
        return trim((string)$value);
    }

    fwrite(STDOUT, "Administrator password: ");
    shell_exec('stty -echo');
    $value = fgets(STDIN);
    shell_exec('stty echo');
    fwrite(STDOUT, PHP_EOL);
    return trim((string)$value);
}

echo "RemoWork administrator setup\n";
echo "This script is CLI-only. Admin accounts cannot be created through public registration.\n";
$name = trim((string)readline('Administrator full name: '));
$email = strtolower(trim((string)readline('Administrator email: ')));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "A valid name and email are required.\n");
    exit(1);
}
$password = hidden_password_input();
if (strlen($password) < 12) {
    fwrite(STDERR, "Use a password of at least 12 characters.\n");
    exit(1);
}

try {
    $pdo = db();
    $stmt = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role,status,email_verified_at) VALUES (?,?,?,'admin','active',NOW())");
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    echo "Administrator created successfully. Log in at /admin/index.php\n";
} catch (PDOException $ex) {
    fwrite(STDERR, "Could not create administrator. The email may already exist or the database may be unavailable.\n");
    error_log($ex->getMessage());
    exit(1);
} finally {
    if (isset($password)) {
        $password = str_repeat("\0", strlen($password));
    }
}
