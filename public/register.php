<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

if (current_user()) {
    redirect(dashboard_path(current_user()['role']));
}

$errors = [];
$fullName = '';
$email = '';
$role = 'employee';
$companyName = '';
$website = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $role = (string)($_POST['role'] ?? 'employee');
    $companyName = trim((string)($_POST['company_name'] ?? ''));
    $website = trim((string)($_POST['website'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirmation'] ?? '');

    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) $errors[] = 'Enter your full name (2–150 characters).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors[] = 'Enter a valid email address.';
    if (!in_array($role, ['employee','employer'], true)) $errors[] = 'Choose a valid account type.';
    if (strlen($password) < 10) $errors[] = 'Your password must contain at least 10 characters.';
    if ($password !== $confirm) $errors[] = 'The password confirmation does not match.';
    if ($role === 'employer' && mb_strlen($companyName) < 2) $errors[] = 'Enter your company or organisation name.';
    if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) $errors[] = 'Enter a valid website URL including https://.';

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();
            $status = $role === 'employer' ? 'pending' : 'active';
            $stmt = $pdo->prepare('INSERT INTO users (full_name,email,password_hash,role,status) VALUES (?,?,?,?,?)');
            $stmt->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT), $role, $status]);
            $userId = (int)$pdo->lastInsertId();

            if ($role === 'employee') {
                $stmt = $pdo->prepare('INSERT INTO user_profiles (user_id,country_code) VALUES (?,?)');
                $stmt->execute([$userId, 'NG']);
            } else {
                $slugBase = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $companyName), '-'));
                $slug = $slugBase . '-' . $userId;
                $stmt = $pdo->prepare('INSERT INTO employer_profiles (user_id,company_name,company_slug,website) VALUES (?,?,?,?)');
                $stmt->execute([$userId, $companyName, $slug, $website !== '' ? $website : null]);
            }

            $pdo->commit();
            session_regenerate_id(true);
            $_SESSION['user'] = ['id'=>$userId,'full_name'=>$fullName,'email'=>$email,'role'=>$role,'status'=>$status];
            set_flash('success', $role === 'employer'
                ? 'Your employer account has been created. It is pending administrator review.'
                : 'Your employee account has been created. Welcome to RemoWork!');
            redirect(dashboard_path($role));
        } catch (PDOException $ex) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $ex->getCode() === '23000'
                ? 'An account with this email address already exists.'
                : 'We could not create your account. Please check the database connection and try again.';
            if ((getenv('APP_DEBUG') ?: 'false') === 'true' && $ex->getCode() !== '23000') {
                error_log($ex->getMessage());
            }
        }
    }
}

page_header('Create account');
?>
<div class="row justify-content-center"><div class="col-lg-7 col-xl-6">
  <div class="page-card p-4 p-lg-5">
    <h1 class="h2 fw-bold mb-2">Create your RemoWork account</h1>
    <p class="text-secondary mb-4">Choose the account that matches how you will use the platform.</p>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="mb-3"><label class="form-label" for="role">I am registering as</label>
        <select class="form-select" id="role" name="role" required>
          <option value="employee" <?= $role==='employee'?'selected':'' ?>>Employee / Job seeker</option>
          <option value="employer" <?= $role==='employer'?'selected':'' ?>>Employer / Recruiter</option>
        </select>
      </div>
      <div class="mb-3"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="150" value="<?= e($fullName) ?>" autocomplete="name" required></div>
      <div id="employerFields" class="<?= $role==='employer'?'':'d-none' ?>">
        <div class="mb-3"><label class="form-label" for="company_name">Company / organisation name</label><input class="form-control" id="company_name" name="company_name" maxlength="190" value="<?= e($companyName) ?>"></div>
        <div class="mb-3"><label class="form-label" for="website">Company website (optional)</label><input class="form-control" type="url" id="website" name="website" placeholder="https://example.com" value="<?= e($website) ?>"></div>
        <div class="alert alert-info small">Employer accounts require administrator review before employer features can be activated.</div>
      </div>
      <div class="mb-3"><label class="form-label" for="email">Email address</label><input class="form-control" type="email" id="email" name="email" maxlength="190" value="<?= e($email) ?>" autocomplete="email" required></div>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" minlength="10" autocomplete="new-password" required><div class="form-text">At least 10 characters.</div></div>
        <div class="col-md-6"><label class="form-label" for="password_confirmation">Confirm password</label><input class="form-control" type="password" id="password_confirmation" name="password_confirmation" minlength="10" autocomplete="new-password" required></div>
      </div>
      <button class="btn btn-primary btn-lg w-100 mt-4" type="submit">Create account</button>
    </form>
    <p class="text-center text-secondary mt-4 mb-0">Already registered? <a href="<?= e(app_url('login.php')) ?>">Log in</a></p>
  </div>
</div></div>
<script>
const roleSelect=document.getElementById('role');
const employerFields=document.getElementById('employerFields');
const companyInput=document.getElementById('company_name');
function toggleEmployerFields(){const show=roleSelect.value==='employer';employerFields.classList.toggle('d-none',!show);companyInput.required=show;}
roleSelect.addEventListener('change',toggleEmployerFields);toggleEmployerFields();
</script>
<?php page_footer(); ?>
