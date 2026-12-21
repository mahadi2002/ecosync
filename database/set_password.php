<?php
declare(strict_types=1);

// Sets a user's password: php database/set_password.php user@example.com
// It asks for the password, so the password never lands in the shell history.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Repositories\UserRepository;
use App\Services\AuthService;

$email = strtolower(trim($argv[1] ?? ''));
if ($email === '') {
    fwrite(STDERR, "Usage: php database/set_password.php <email>\n");
    exit(1);
}

echo "New password for $email (at least 8 characters): ";
$password = rtrim((string) fgets(STDIN), "\r\n");
if (mb_strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
    fwrite(STDERR, "Use 8 to 72 characters, without null characters. Nothing was changed.\n");
    exit(1);
}

$changed = (new UserRepository(Database::connection()))
    ->updatePassword($email, AuthService::hashPassword($password));
echo $changed ? "Password changed.\n" : "No account has that email.\n";
exit($changed ? 0 : 1);
