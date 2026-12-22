<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user=require_role('employee');$pdo=db();
$stmt=$pdo->prepare('SELECT professional_title,country_code,experience_level,bio,cv_path FROM user_profiles WHERE user_id=?');$stmt->execute([$user['id']]);$profile=$stmt->fetch()?:[];
$s=$pdo->prepare('SELECT COUNT(*) FROM saved_jobs WHERE user_id=?');$s->execute([$user['id']]);$savedCount=(int)$s->fetchColumn();
$s=$pdo->prepare("SELECT COUNT(*) FROM applications WHERE user_id=?");$s->execute([$user['id']]);$applicationCount=(int)$s->fetchColumn();
$s=$pdo->prepare("SELECT a.application_status,a.applied_at,j.title,j.slug,e.name AS company_name FROM applications a INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id WHERE a.user_id=? ORDER BY COALESCE(a.applied_at,a.updated_at) DESC LIMIT 5");$s->execute([$user['id']]);$recent=$s->fetchAll();
page_header('Employee dashboard');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><span class="badge text-bg-success mb-2">Employee account</span><h1 class="h2 fw-bold mb-1">Hello, <?= e($user['full_name']) ?></h1><p class="text-secondary mb-0">Your remote job search starts here.</p></div><div class="d-flex gap-2"><a class="btn btn-outline-primary" href="<?= e(app_url('employee/profile.php')) ?>">My profile / CV</a><a class="btn btn-primary" href="<?= e(app_url('jobs.php')) ?>">Browse jobs</a></div></div>
<div class="row g-3 mb-4">
<div class="col-md-4"><div class="page-card p-4 h-100"><div class="small text-secondary">Saved jobs</div><div class="h2 fw-bold"><?= number_format($savedCount) ?></div><a href="<?= e(app_url('employee/saved-jobs.php')) ?>">View saved jobs →</a></div></div>
<div class="col-md-4"><div class="page-card p-4 h-100"><div class="small text-secondary">Applications</div><div class="h2 fw-bold"><?= number_format($applicationCount) ?></div><a href="<?= e(app_url('employee/applications.php')) ?>">Track applications →</a></div></div>
<div class="col-md-4"><div class="page-card p-4 h-100"><div class="small text-secondary">CV status</div><div class="h2 fw-bold"><?= !empty($profile['cv_path'])?'Uploaded':'Missing' ?></div><a href="<?= e(app_url('employee/profile.php')) ?>">Manage professional profile →</a></div></div></div>
<div class="page-card p-4"><div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 fw-bold mb-0">Recent applications</h2><a href="<?= e(app_url('employee/applications.php')) ?>">View all</a></div>
<?php if(!$recent): ?><p class="text-secondary mb-0">No applications yet. <a href="<?= e(app_url('jobs.php')) ?>">Browse available jobs</a> to get started.</p><?php else: ?><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Position</th><th>Company</th><th>Status</th><th>Applied</th></tr></thead><tbody><?php foreach($recent as $item): ?><tr><td><a href="<?= e(app_url('job.php?slug='.urlencode($item['slug']))) ?>"><?= e($item['title']) ?></a></td><td><?= e($item['company_name']) ?></td><td><?= e(ucfirst($item['application_status'])) ?></td><td><?= e($item['applied_at']??'—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php page_footer(); ?>
