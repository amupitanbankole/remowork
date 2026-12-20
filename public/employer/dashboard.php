<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user = require_role('employer');
$stmt = db()->prepare('SELECT company_name,website,verification_status FROM employer_profiles WHERE user_id=?');
$stmt->execute([$user['id']]);
$company = $stmt->fetch() ?: [];
page_header('Employer dashboard');
?>
<div class="mb-4"><span class="badge text-bg-primary mb-2">Employer account</span><h1 class="h2 fw-bold mb-1">Welcome, <?= e($user['full_name']) ?></h1><p class="text-secondary mb-0">Manage your organisation and prepare to publish remote vacancies.</p></div>
<?php if (($user['status'] ?? '') === 'pending' || ($company['verification_status'] ?? '') !== 'verified'): ?>
  <div class="alert alert-warning"><strong>Account review pending.</strong> Your employer account has been created and is awaiting administrator review. Job posting will become available after approval.</div>
<?php endif; ?>
<div class="page-card p-4 mb-3"><h2 class="h5 fw-bold">Organisation profile</h2><dl class="row mb-0"><dt class="col-sm-3">Company</dt><dd class="col-sm-9"><?= e($company['company_name'] ?? 'Not provided') ?></dd><dt class="col-sm-3">Website</dt><dd class="col-sm-9"><?= $company['website'] ? '<a href="'.e($company['website']).'" rel="noopener noreferrer" target="_blank">'.e($company['website']).'</a>' : 'Not provided' ?></dd><dt class="col-sm-3">Review status</dt><dd class="col-sm-9"><?= e(ucfirst($company['verification_status'] ?? 'pending')) ?></dd></dl></div>
<div class="page-card p-4"><h2 class="h5 fw-bold">Employer workspace</h2><p class="text-secondary mb-0">Job posting, applicant management and employer analytics will be introduced after administrator approval in later phases.</p></div>
<?php page_footer(); ?>
