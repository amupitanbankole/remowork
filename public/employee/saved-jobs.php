<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user=require_role('employee');
$s=db()->prepare("SELECT j.title,j.slug,j.employment_type,e.name AS company_name,s.created_at FROM saved_jobs s INNER JOIN jobs j ON j.id=s.job_id INNER JOIN employers e ON e.id=j.employer_id WHERE s.user_id=? AND j.status='published' ORDER BY s.created_at DESC");
$s->execute([$user['id']]);$jobs=$s->fetchAll();page_header('Saved jobs');
?>
<div class="d-flex justify-content-between mb-4"><div><h1 class="h2 fw-bold">Saved jobs</h1><p class="text-secondary">Vacancies you bookmarked for later.</p></div><a class="btn btn-outline-primary align-self-start" href="<?= e(app_url('jobs.php')) ?>">Browse jobs</a></div>
<div class="row g-3"><?php foreach($jobs as $job): ?><div class="col-12"><div class="page-card p-3 d-flex justify-content-between gap-3"><div><div class="small text-secondary"><?= e($job['company_name']) ?></div><h2 class="h5"><a href="<?= e(app_url('job.php?slug='.urlencode($job['slug']))) ?>"><?= e($job['title']) ?></a></h2><span class="small text-secondary"><?= e(str_replace('_',' ',ucfirst($job['employment_type']))) ?></span></div><a class="btn btn-outline-primary btn-sm align-self-center" href="<?= e(app_url('job.php?slug='.urlencode($job['slug']))) ?>">View</a></div></div><?php endforeach; ?><?php if(!$jobs): ?><div class="col-12"><div class="page-card p-5 text-center"><h2 class="h5">No saved jobs yet</h2><p class="text-secondary">Browse vacancies and save the ones you want to revisit.</p><a class="btn btn-primary" href="<?= e(app_url('jobs.php')) ?>">Find jobs</a></div></div><?php endif; ?></div>
<?php page_footer(); ?>