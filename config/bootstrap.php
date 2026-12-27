<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/subscriptions.php';
require_once __DIR__ . '/paystack.php';
require_once __DIR__ . '/payment-verification.php';

date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Africa/Lagos');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $configured = getenv('APP_URL') ?: '';
    $basePath = $configured ? (parse_url($configured, PHP_URL_PATH) ?: '') : '';
    $basePath = rtrim($basePath, '/');
    return $basePath . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your form session expired. Please go back, refresh the page and try again.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return is_array($flash) ? $flash : null;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
    if (($user['status'] ?? '') === 'suspended') {
        $_SESSION = [];
        session_destroy();
        redirect('login.php');
    }
    return $user;
}

function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
    return $user;
}

function dashboard_path(string $role): string
{
    return match ($role) {
        'admin' => 'admin/index.php',
        'employer' => 'employer/dashboard.php',
        default => 'employee/dashboard.php',
    };
}

function page_header(string $title): void
{
    $user = current_user();
    $flash = get_flash();
    $appName = getenv('APP_NAME') ?: 'RemoWork';
    $unreadNotifications = $user ? unread_notification_count(db(), (int) $user['id']) : 0;
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> | <?= e($appName) ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <style>
            body{background:#f5f8fc;color:#17243a}.navbar-brand{font-weight:800;color:#142b4a}
            .page-card{border:1px solid #e6edf5;border-radius:1rem;background:#fff}
            .btn-primary{background:#2457a6;border-color:#2457a6}
        </style>
    </head>
    <body>
    <nav class="navbar navbar-expand-lg bg-white border-bottom">
      <div class="container py-2">
        <a class="navbar-brand fs-4" href="<?= e(app_url('index.php')) ?>"><?= e($appName) ?>.</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="nav">
          <div class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
            <a class="nav-link" href="<?= e(app_url('index.php')) ?>">Home</a>
            <?php if ($user): ?>
              <a class="nav-link" href="<?= e(app_url(dashboard_path($user['role']))) ?>">Dashboard</a>
              <?php if (($user['role'] ?? '') === 'employer'): ?><a class="nav-link" href="<?= e(app_url('employer/subscriptions.php')) ?>">Plans</a><?php endif; ?>
              <a class="nav-link" href="<?= e(app_url('notifications.php')) ?>">Notifications <?php if ($unreadNotifications > 0): ?><span class="badge text-bg-danger"><?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?></span><?php endif; ?></a>
              <span class="navbar-text small text-secondary"><?= e($user['full_name']) ?> · <?= e(ucfirst($user['role'])) ?></span>
              <form method="post" action="<?= e(app_url('logout.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button class="btn btn-outline-secondary btn-sm" type="submit">Log out</button>
              </form>
            <?php else: ?>
              <a class="nav-link" href="<?= e(app_url('login.php')) ?>">Log in</a>
              <a class="btn btn-primary btn-sm" href="<?= e(app_url('register.php')) ?>">Create account</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </nav>
    <main class="container py-4 py-lg-5">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
          <?= e($flash['message']) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>
    <?php
}

function page_footer(): void
{
    ?>
    </main>
    <footer class="border-top bg-white py-4"><div class="container small text-secondary">© <?= date('Y') ?> RemoWork · Remote opportunities with clear applicant eligibility.</div></footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    </body></html>
    <?php
}
