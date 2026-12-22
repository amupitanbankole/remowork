<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user = require_role('employer');
$stmt = db()->prepare(
    'SELECT ep.company_name, ep.website, ep.verification_status, u.status AS account_status
     FROM employer_profiles ep INNER JOIN users u ON u.id = ep.user_id
     WHERE ep.user_id = ?'
);
$stmt->execute([$user['id']]);
$company = $stmt->fetch() ?: [];
$reviewStatus = $company['verification_status'] ?? 'pending';
page_header('Employer dashboard');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
 <div><span class="badge text-bg-primary mb-2">Employer account</span><h1 class="h2 fw-bold mb-1">Welcome, <?= e($user['full_name']) ?></h1><p class="text-secondary mb-0">Manage your organisation and remote vacancies.</p></div>
 <?php if ($reviewStatus === 'verified' && ($company['account_status'] ?? '') === 'active'): ?>
   <a class="btn btn-primary" href="<?= e(app_url('employer/job-create.php')) ?>">Post a job</a>
 <?php endif; ?>
</div>
<?php if ($reviewStatus === 'pending'): ?>
  <div class="alert alert-warning"><strong>Account review pending.</strong> Your employer account is awaiting administrator review. Job posting remains unavailable until approval.</div>
<?php elseif ($reviewStatus === 'rejected'): ?>
  <div class="alert alert-danger"><strong>Employer application not approved.</strong> Your organisation did not pass the current review. Please contact RemoWork support if you believe this decision needs review. Job posting is unavailable.</div>
<?php elseif ($reviewStatus === 'verified'): ?>
  <div class="alert alert-success"><strong>Employer approved.</strong> Your organisation has been verified. You can now submit vacancies for administrator review.</div>
<?php endif; ?>
<div class="page-card p-4 mb-3"><h2 class="h5 fw-bold">Organisation profile</h2><dl class="row mb-0"><dt class="col-sm-3">Company</dt><dd class="col-sm-9"><?= e($company['company_name'] ?? 'Not provided') ?></dd><dt class="col-sm-3">Website</dt><dd class="col-sm-9"><?= !empty($company['website']) ? '<a href="'.e($company['website']).'" rel="noopener noreferrer" target="_blank">'.e($company['website']).'</a>' : 'Not provided' ?></dd><dt class="col-sm-3">Review status</dt><dd class="col-sm-9"><?= e(ucfirst($reviewStatus)) ?></dd></dl></div>
<?php if ($reviewStatus === 'verified'): ?>
<div class="page-card p-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><div><h2 class="h5 fw-bold mb-1">Your vacancies</h2><p class="text-secondary mb-0">Submit vacancies and track their moderation status.</p></div><a class="btn btn-outline-primary" href="<?= e(app_url('employer/jobs.php')) ?>">Manage job listings</a></div></div>
<?php else: ?>
<div class="page-card p-4"><h2 class="h5 fw-bold">Employer workspace</h2><p class="text-secondary mb-0">Job posting will become available after your organisation is approved.</p></div>
<?php endif; ?>
<?php page_footer(); ?>