<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

if (current_user()) redirect(dashboard_path(current_user()['role']));
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter your email address and password.';
    } else {
        try {
            $stmt = db()->prepare('SELECT id,full_name,email,password_hash,role,status FROM users WHERE email=? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($password, $user['password_hash'])) {
                $error = 'The email address or password is incorrect.';
            } elseif ($user['status'] === 'suspended') {
                $error = 'This account has been suspended. Please contact support.';
            } else {
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    $update = db()->prepare('UPDATE users SET password_hash=? WHERE id=?');
                    $update->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }
                session_regenerate_id(true);
                unset($user['password_hash']);
                $_SESSION['user'] = $user;
                set_flash('success', 'Welcome back, ' . $user['full_name'] . '.');
                redirect(dashboard_path($user['role']));
            }
        } catch (PDOException $ex) {
            $error = 'Login is temporarily unavailable. Please try again.';
            error_log($ex->getMessage());
        }
    }
}
page_header('Log in');
?>
<div class="row justify-content-center"><div class="col-md-7 col-lg-5">
  <div class="page-card p-4 p-lg-5">
    <h1 class="h2 fw-bold mb-2">Welcome back</h1><p class="text-secondary mb-4">Log in to your RemoWork account.</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="mb-3"><label class="form-label" for="email">Email address</label><input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required></div>
      <div class="mb-3"><label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required></div>
      <button class="btn btn-primary btn-lg w-100" type="submit">Log in</button>
    </form>
    <p class="text-center text-secondary mt-4 mb-0">New to RemoWork? <a href="<?= e(app_url('register.php')) ?>">Create an account</a></p>
  </div>
</div></div>
<?php page_footer(); ?>
