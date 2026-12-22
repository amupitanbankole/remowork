<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
$pdo=db(); $slug=trim((string)($_GET['slug']??''));
$stmt=$pdo->prepare("SELECT j.*,e.name AS company_name,e.website AS company_website,c.name AS category_name,CASE WHEN j.remote_scope='worldwide' OR EXISTS(SELECT 1 FROM job_countries jc WHERE jc.job_id=j.id AND jc.country_code='NG' AND jc.eligibility_type='eligible') THEN 1 ELSE 0 END AS accepts_ng FROM jobs j INNER JOIN employers e ON e.id=j.employer_id LEFT JOIN categories c ON c.id=j.category_id WHERE j.slug=? AND j.status='published' AND (j.expires_at IS NULL OR j.expires_at>=CURDATE()) LIMIT 1");
$stmt->execute([$slug]); $job=$stmt->fetch();
if(!$job){http_response_code(404);page_header('Vacancy not found');echo '<div class="page-card p-5 text-center"><h1 class="h4">This vacancy is unavailable.</h1><a class="btn btn-primary" href="'.e(app_url('jobs.php')).'">Browse jobs</a></div>';page_footer();exit;}
$user=current_user();$saved=false;$application=null;
if($user && $user['role']==='employee'){
$s=$pdo->prepare('SELECT id FROM saved_jobs WHERE user_id=? AND job_id=?');$s->execute([$user['id'],$job['id']]);$saved=(bool)$s->fetchColumn();
$a=$pdo->prepare('SELECT application_status FROM applications WHERE user_id=? AND job_id=?');$a->execute([$user['id'],$job['id']]);$application=$a->fetch()?:null;
}
page_header($job['title']);
?>
<div class="mb-3"><a href="<?= e(app_url('jobs.php')) ?>">← Back to job search</a></div>
<article class="page-card p-4 p-lg-5"><div class="d-flex flex-wrap justify-content-between gap-3"><div><div class="text-secondary"><?= e($job['company_name']) ?><?= $job['category_name']?' · '.e($job['category_name']):'' ?></div><h1 class="h2 fw-bold"><?= e($job['title']) ?></h1><div class="d-flex flex-wrap gap-2"><span class="badge text-bg-light"><?= e(str_replace('_',' ',ucfirst($job['employment_type']))) ?></span><span class="badge text-bg-light"><?= e(ucfirst($job['experience_level'])) ?></span><span class="badge text-bg-<?= (int)$job['accepts_ng']?'success':'warning' ?>"><?= (int)$job['accepts_ng']?'Nigeria eligible':'Nigeria eligibility not confirmed' ?></span></div></div><div class="fw-semibold"><?php if($job['salary_min']!==null||$job['salary_max']!==null): ?><?= e($job['salary_currency']??'') ?> <?= e($job['salary_min']??'—') ?> – <?= e($job['salary_max']??'—') ?> / <?= e($job['salary_period']??'') ?><?php else: ?>Salary not disclosed<?php endif; ?></div></div><hr>
<div class="row g-4"><div class="col-lg-8"><h2 class="h5 fw-bold">Job description</h2><div><?= nl2br(e($job['description'])) ?></div></div><aside class="col-lg-4"><div class="bg-light rounded-3 p-3"><h2 class="h6 fw-bold">Job information</h2><p class="small"><strong>Remote scope:</strong> <?= e(str_replace('_',' ',ucfirst($job['remote_scope']))) ?></p><p class="small"><strong>Company:</strong> <?= e($job['company_name']) ?></p><?php if($job['company_website']): ?><a href="<?= e($job['company_website']) ?>" target="_blank" rel="noopener noreferrer">Company website</a><?php endif; ?></div><div class="d-grid gap-2 mt-3">
<?php if(!$user): ?><a class="btn btn-primary" href="<?= e(app_url('login.php')) ?>">Log in to apply</a>
<?php elseif($user['role']!=='employee'): ?><div class="alert alert-info small">Use an employee account to save and apply for this vacancy.</div>
<?php else: ?>
<?php if((int)$job['accepts_ng']===1): ?><?php if($application && $application['application_status']!=='withdrawn'): ?><div class="alert alert-success small">Application status: <?= e(ucfirst($application['application_status'])) ?>.</div><a class="btn btn-outline-primary w-100" href="<?= e(app_url('employee/applications.php')) ?>">Track application</a><?php else: ?><a class="btn btn-primary w-100" href="<?= e(app_url('apply.php?job_id='.(int)$job['id'])) ?>">Apply on RemoWork</a><?php endif; ?><?php else: ?><div class="alert alert-warning small">Eligibility for applicants in Nigeria is not confirmed. Applications are disabled.</div><?php endif; ?>
<form method="post" action="<?= e(app_url('save-job.php')) ?>"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>"><input type="hidden" name="action" value="<?= $saved?'remove':'save' ?>"><button class="btn btn-outline-primary w-100"><?= $saved?'Remove saved job':'Save job' ?></button></form>
<?php endif; ?></div></aside></div></article>
<?php page_footer(); ?>
