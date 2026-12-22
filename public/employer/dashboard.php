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
<div class="mb-4"><span class="badge text-bg-primary mb-2">Employer account</span><h1 class="h2 fw-bold mb-1">Welcome, <?= e($user['full_name']) ?></h1><p class="text-secondary mb-0">Manage your organisation and prepare to publish remote vacancies.</p></div>
<?php if ($reviewStatus === 'pending'): ?>
  <div class="alert alert-warning"><strong>Account review pending.</strong> Your employer account is awaiting administrator review. Job publishing remains unavailable until approval.</div>
<?php elseif ($reviewStatus === 'rejected'): ?>
  <div class="alert alert-danger"><strong>Employer application not approved.</strong> Your organisation did not pass the current review. Please contact RemoWork support if you believe this decision needs review. Job publishing is unavailable.</div>
<?php elseif ($reviewStatus === 'verified'): ?>
  <div class="alert alert-success"><strong>Employer approved.</strong> Your organisation has been verified by the RemoWork team. Employer publishing features can now be enabled.</div>
<?php endif; ?>
<div class="page-card p-4 mb-3"><h2 class="h5 fw-bold">Organisation profile</h2><dl class="row mb-0"><dt class="col-sm-3">Company</dt><dd class="col-sm-9"><?= e($company['company_name'] ?? 'Not provided') ?></dd><dt class="col-sm-3">Website</dt><dd class="col-sm-9"><?= !empty($company['website']) ? '<a href="'.e($company['website']).'" rel="noopener noreferrer" target="_blank">'.e($company['website']).'</a>' : 'Not provided' ?></dd><dt class="col-sm-3">Review status</dt><dd class="col-sm-9"><?= e(ucfirst($reviewStatus)) ?></dd></dl></div>
<div class="page-card p-4"><h2 class="h5 fw-bold">Employer workspace</h2><p class="text-secondary mb-0"><?= $reviewStatus === 'verified' ? 'Your account is approved. Job posting and applicant management will be added in the next Phase 2 modules.' : 'Job posting and applicant management will be available after your organisation is approved.' ?></p></div>
<?php page_footer(); ?>