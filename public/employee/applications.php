<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user=require_role('employee');
$s=db()->prepare("SELECT a.application_status,a.applied_at,a.updated_at,a.interview_at,a.interview_location,a.interview_message,j.title,j.slug,e.name AS company_name FROM applications a INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id WHERE a.user_id=? ORDER BY COALESCE(a.applied_at,a.updated_at) DESC");
$s->execute([$user['id']]); $items=$s->fetchAll();
$styles=['applied'=>'primary','reviewing'=>'info','shortlisted'=>'success','interview'=>'warning','offered'=>'success','hired'=>'success','rejected'=>'danger','withdrawn'=>'secondary'];
page_header('My applications');
?>
<div class="d-flex justify-content-between mb-4"><div><h1 class="h2 fw-bold">My applications</h1><p class="text-secondary">Track the recruitment progress of applications submitted through RemoWork.</p></div><a class="btn btn-outline-primary align-self-start" href="<?= e(app_url('jobs.php')) ?>">Browse jobs</a></div>
<?php if(!$items): ?><div class="page-card p-4 text-center text-secondary">No applications yet. <a href="<?= e(app_url('jobs.php')) ?>">Browse available jobs</a>.</div><?php endif; ?>
<?php foreach($items as $item): ?><div class="page-card p-4 mb-3"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="h5 fw-bold mb-1"><a class="text-decoration-none" href="<?= e(app_url('job.php?slug='.urlencode($item['slug']))) ?>"><?= e($item['title']) ?></a></h2><div class="text-secondary small"><?= e($item['company_name']) ?> · Submitted <?= e($item['applied_at']??$item['updated_at']) ?></div></div><span class="badge text-bg-<?= e($styles[$item['application_status']]??'secondary') ?> align-self-start"><?= e(ucfirst($item['application_status'])) ?></span></div>
<?php if($item['application_status']==='interview' || $item['interview_at'] || $item['interview_message']): ?><div class="alert alert-info mt-3 mb-0"><strong>Interview / employer update</strong><?php if($item['interview_at']): ?><div>Date and time: <?= e($item['interview_at']) ?></div><?php endif; ?><?php if($item['interview_location']): ?><div>Location / meeting link: <?= e($item['interview_location']) ?></div><?php endif; ?><?php if($item['interview_message']): ?><p class="mb-0 mt-2"><?= nl2br(e($item['interview_message'])) ?></p><?php endif; ?></div><?php endif; ?>
</div><?php endforeach; ?>
<?php page_footer(); ?>
