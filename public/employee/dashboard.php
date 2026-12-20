<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user = require_role('employee');
$stmt = db()->prepare('SELECT professional_title,country_code,experience_level,bio FROM user_profiles WHERE user_id=?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch() ?: [];
page_header('Employee dashboard');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><span class="badge text-bg-success mb-2">Employee account</span><h1 class="h2 fw-bold mb-1">Hello, <?= e($user['full_name']) ?></h1><p class="text-secondary mb-0">Your remote job search starts here.</p></div>
  <a class="btn btn-primary" href="<?= e(app_url('jobs.php')) ?>">Browse jobs</a>
</div>
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="page-card p-4 h-100"><div class="text-secondary small">Saved jobs</div><div class="h2 fw-bold mb-0">0</div><span class="small text-secondary">Your bookmarks will appear here.</span></div></div>
  <div class="col-md-4"><div class="page-card p-4 h-100"><div class="text-secondary small">Applications</div><div class="h2 fw-bold mb-0">0</div><span class="small text-secondary">Track applications in a future update.</span></div></div>
  <div class="col-md-4"><div class="page-card p-4 h-100"><div class="text-secondary small">Profile country</div><div class="h2 fw-bold mb-0"><?= e($profile['country_code'] ?? 'NG') ?></div><span class="small text-secondary">Eligibility matching is coming next.</span></div></div>
</div>
<div class="page-card p-4"><h2 class="h5 fw-bold">Your employee workspace</h2><p class="text-secondary mb-0">Your account is active. Job search, saved vacancies, CV management and application tracking will be enabled in Phase 2.</p></div>
<?php page_footer(); ?>
