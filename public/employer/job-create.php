<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user = require_role('employer');
$pdo = db();

$profileStmt = $pdo->prepare(
    "SELECT ep.*, u.status AS account_status
     FROM employer_profiles ep INNER JOIN users u ON u.id = ep.user_id
     WHERE ep.user_id = ? LIMIT 1"
);
$profileStmt->execute([$user['id']]);
$profile = $profileStmt->fetch();

if (!$profile || $profile['verification_status'] !== 'verified' || $profile['account_status'] !== 'active') {
    http_response_code(403);
    page_header('Job posting unavailable');
    echo '<div class="alert alert-warning">Only approved and active employer accounts can submit job vacancies.</div>';
    echo '<a class="btn btn-outline-primary" href="'.e(app_url('employer/dashboard.php')).'">Return to dashboard</a>';
    page_footer();
    exit;
}

// Link this approved account to the platform employer record used by the jobs table.
$employerStmt = $pdo->prepare('SELECT id FROM employers WHERE owner_user_id = ? LIMIT 1');
$employerStmt->execute([$user['id']]);
$employerId = $employerStmt->fetchColumn();
if (!$employerId) {
    $baseSlug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $profile['company_name']), '-'));
    $slug = ($baseSlug !== '' ? $baseSlug : 'employer') . '-' . $user['id'];
    $insertEmployer = $pdo->prepare(
        'INSERT INTO employers (owner_user_id, name, slug, website, description, headquarters_country, verification_status)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insertEmployer->execute([
        $user['id'], $profile['company_name'], $slug, $profile['website'],
        $profile['company_description'], 'NG', 'verified'
    ]);
    $employerId = (int)$pdo->lastInsertId();
}

$categories = $pdo->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
$errors = [];
$values = [
    'title'=>'','category_id'=>'','employment_type'=>'full_time','experience_level'=>'entry',
    'remote_scope'=>'unknown','accepts_nigeria'=>'','salary_min'=>'','salary_max'=>'','salary_currency'=>'USD',
    'salary_period'=>'year','application_url'=>'','description'=>''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $default) {
        $values[$key] = $key === 'accepts_nigeria' ? (isset($_POST[$key]) ? '1' : '') : trim((string)($_POST[$key] ?? $default));
    }

    if (mb_strlen($values['title']) < 5 || mb_strlen($values['title']) > 220) $errors[] = 'Job title must be between 5 and 220 characters.';
    if (mb_strlen($values['description']) < 80) $errors[] = 'Please provide a detailed job description (at least 80 characters).';
    if (!in_array($values['employment_type'], ['full_time','part_time','contract','temporary','internship','freelance'], true)) $errors[] = 'Choose a valid employment type.';
    if (!in_array($values['experience_level'], ['entry','junior','mid','senior','lead','executive'], true)) $errors[] = 'Choose a valid experience level.';
    if (!in_array($values['remote_scope'], ['worldwide','region_restricted','country_restricted','unknown'], true)) $errors[] = 'Choose a valid remote eligibility scope.';
    if ($values['category_id'] !== '' && !ctype_digit($values['category_id'])) $errors[] = 'Choose a valid job category.';
    if (!filter_var($values['application_url'], FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($values['application_url'], PHP_URL_SCHEME)), ['http','https'], true)) $errors[] = 'Enter a valid application URL beginning with https:// or http://.';
    if ($values['salary_min'] !== '' && (!is_numeric($values['salary_min']) || (float)$values['salary_min'] < 0)) $errors[] = 'Minimum salary must be a non-negative number.';
    if ($values['salary_max'] !== '' && (!is_numeric($values['salary_max']) || (float)$values['salary_max'] < 0)) $errors[] = 'Maximum salary must be a non-negative number.';
    if ($values['salary_min'] !== '' && $values['salary_max'] !== '' && (float)$values['salary_min'] > (float)$values['salary_max']) $errors[] = 'Maximum salary cannot be lower than minimum salary.';

    $currency = strtoupper($values['salary_currency']);
    $period = $values['salary_period'];
    if (($values['salary_min'] !== '' || $values['salary_max'] !== '') && !preg_match('/^[A-Z]{3}$/', $currency)) $errors[] = 'Enter a valid three-letter salary currency code.';
    if (!in_array($period, ['hour','day','week','month','year'], true)) $errors[] = 'Choose a valid salary period.';

    if ($values['category_id'] !== '') {
        $categoryCheck = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE id = ? AND is_active = 1');
        $categoryCheck->execute([(int)$values['category_id']]);
        if ((int)$categoryCheck->fetchColumn() !== 1) $errors[] = 'The selected category is not available.';
    }

    if (!$errors) {
        $slugBase = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $values['title']), '-'));
        $slug = ($slugBase !== '' ? $slugBase : 'vacancy') . '-' . bin2hex(random_bytes(5));
        $insert = $pdo->prepare(
            "INSERT INTO jobs
             (employer_id, category_id, title, slug, description, employment_type, experience_level,
              remote_scope, salary_min, salary_max, salary_currency, salary_period, application_url, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );
        $insert->execute([
            $employerId,
            $values['category_id'] !== '' ? (int)$values['category_id'] : null,
            $values['title'], $slug, $values['description'], $values['employment_type'],
            $values['experience_level'], $values['remote_scope'],
            $values['salary_min'] !== '' ? $values['salary_min'] : null,
            $values['salary_max'] !== '' ? $values['salary_max'] : null,
            ($values['salary_min'] !== '' || $values['salary_max'] !== '') ? $currency : null,
            ($values['salary_min'] !== '' || $values['salary_max'] !== '') ? $period : null,
            $values['application_url']
        ]);
        $newJobId = (int)$pdo->lastInsertId();
        if ($values['accepts_nigeria'] === '1') {
            $countryInsert = $pdo->prepare("INSERT INTO job_countries (job_id, country_code, eligibility_type, checked_at) VALUES (?, 'NG', 'eligible', NOW())");
            $countryInsert->execute([$newJobId]);
        }
        set_flash('success', 'Your vacancy has been submitted and is awaiting administrator review.');
        redirect('employer/jobs.php');
    }
}

page_header('Post a job');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
 <div><h1 class="h2 fw-bold mb-1">Post a remote job</h1><p class="text-secondary mb-0">Submitted vacancies are reviewed before they appear publicly.</p></div>
 <a class="btn btn-outline-secondary" href="<?= e(app_url('employer/jobs.php')) ?>">My job listings</a>
</div>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
<div class="page-card p-4 p-lg-5">
<form method="post">
 <?= csrf_field() ?>
 <div class="mb-3"><label class="form-label" for="title">Job title *</label><input class="form-control" id="title" name="title" maxlength="220" value="<?= e($values['title']) ?>" required></div>
 <div class="row g-3">
  <div class="col-md-6"><label class="form-label" for="category_id">Category</label><select class="form-select" id="category_id" name="category_id"><option value="">Select category</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= $values['category_id']===(string)$category['id']?'selected':'' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label" for="employment_type">Employment type *</label><select class="form-select" id="employment_type" name="employment_type"><?php foreach (['full_time'=>'Full-time','part_time'=>'Part-time','contract'=>'Contract','temporary'=>'Temporary','internship'=>'Internship','freelance'=>'Freelance'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $values['employment_type']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label" for="experience_level">Experience level *</label><select class="form-select" id="experience_level" name="experience_level"><?php foreach (['entry'=>'Entry level','junior'=>'Junior','mid'=>'Mid-level','senior'=>'Senior','lead'=>'Lead','executive'=>'Executive'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $values['experience_level']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label" for="remote_scope">Who can apply? *</label><select class="form-select" id="remote_scope" name="remote_scope"><?php foreach (['worldwide'=>'Worldwide','region_restricted'=>'Selected regions only','country_restricted'=>'Selected countries only','unknown'=>'Not yet confirmed'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $values['remote_scope']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><div class="form-text">Choose accurately. Worldwide listings automatically include Nigeria; otherwise confirm below if applicants based in Nigeria are eligible.</div></div>
 </div>
 <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="accepts_nigeria" name="accepts_nigeria" value="1" <?= $values['accepts_nigeria']==='1'?'checked':'' ?>><label class="form-check-label" for="accepts_nigeria">Applicants based in Nigeria are eligible for this role</label><div class="form-text">Only tick this if your hiring policy and application process explicitly accept candidates located in Nigeria.</div></div>
 <hr class="my-4"><h2 class="h5 fw-bold">Salary (optional)</h2>
 <div class="row g-3 mb-4">
  <div class="col-md-3"><label class="form-label" for="salary_min">Minimum</label><input class="form-control" type="number" min="0" step="0.01" id="salary_min" name="salary_min" value="<?= e($values['salary_min']) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="salary_max">Maximum</label><input class="form-control" type="number" min="0" step="0.01" id="salary_max" name="salary_max" value="<?= e($values['salary_max']) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="salary_currency">Currency</label><select class="form-select" id="salary_currency" name="salary_currency"><?php foreach (['USD','NGN','GBP','EUR','CAD','AUD'] as $code): ?><option value="<?= e($code) ?>" <?= $values['salary_currency']===$code?'selected':'' ?>><?= e($code) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="salary_period">Pay period</label><select class="form-select" id="salary_period" name="salary_period"><?php foreach (['hour'=>'Hourly','day'=>'Daily','week'=>'Weekly','month'=>'Monthly','year'=>'Yearly'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $values['salary_period']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
 </div>
 <div class="mb-3"><label class="form-label" for="application_url">Application URL *</label><input class="form-control" type="url" id="application_url" name="application_url" placeholder="https://company.com/careers/job" value="<?= e($values['application_url']) ?>" required><div class="form-text">Use the official application page for this vacancy.</div></div>
 <div class="mb-4"><label class="form-label" for="description">Job description and requirements *</label><textarea class="form-control" id="description" name="description" rows="10" required><?= e($values['description']) ?></textarea></div>
 <button class="btn btn-primary btn-lg" type="submit">Submit for review</button>
</form>
</div>
<?php page_footer(); ?>