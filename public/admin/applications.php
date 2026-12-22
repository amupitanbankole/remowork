<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
require_role('admin');
$pdo=db();
$statuses=['applied','reviewing','shortlisted','interview','offered','hired','rejected','withdrawn'];
$filter=(string)($_GET['status']??'');
if(!in_array($filter,$statuses,true)) $filter='';
$summary=$pdo->query('SELECT application_status,COUNT(*) AS total FROM applications GROUP BY application_status')->fetchAll();
$sql="SELECT a.id,a.application_status,a.applied_at,u.full_name,u.email,j.title,e.name AS company_name
 FROM applications a INNER JOIN users u ON u.id=a.user_id INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id";
$params=[];
if($filter!==''){$sql.=' WHERE a.application_status=?';$params[]=$filter;}
$sql.=' ORDER BY a.applied_at DESC,a.id DESC LIMIT 250';
$stmt=$pdo->prepare($sql);$stmt->execute($params);$items=$stmt->fetchAll();
page_header('Application oversight');
?>
<div class="mb-4"><h1 class="h2 fw-bold">Application oversight</h1><p class="text-secondary">Read-only platform-wide recruitment activity. Employers retain control of their own candidate decisions.</p></div>
<div class="row g-3 mb-4"><?php foreach($statuses as $status): $count=0;foreach($summary as $row){if($row['application_status']===$status){$count=(int)$row['total'];break;}} ?><div class="col-6 col-md-3"><div class="page-card p-3"><div class="small text-secondary"><?= e(ucfirst($status)) ?></div><div class="h3 fw-bold mb-0"><?= number_format($count) ?></div></div></div><?php endforeach; ?></div>
<div class="page-card p-3 p-lg-4"><form method="get" class="row g-2 mb-3"><div class="col-md-9"><select class="form-select" name="status"><option value="">All application statuses</option><?php foreach($statuses as $status): ?><option value="<?= e($status) ?>" <?= $filter===$status?'selected':'' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></div><div class="col-md-3"><button class="btn btn-primary w-100">Filter</button></div></form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Candidate</th><th>Vacancy</th><th>Employer</th><th>Status</th><th>Applied</th></tr></thead><tbody><?php foreach($items as $item): ?><tr><td><strong><?= e($item['full_name']) ?></strong><div class="small text-secondary"><?= e($item['email']) ?></div></td><td><?= e($item['title']) ?></td><td><?= e($item['company_name']) ?></td><td><?= e(ucfirst($item['application_status'])) ?></td><td><?= e($item['applied_at']??'—') ?></td></tr><?php endforeach; ?><?php if(!$items): ?><tr><td colspan="5" class="text-center text-secondary py-4">No applications found.</td></tr><?php endif; ?></tbody></table></div><p class="small text-secondary mb-0">Showing up to 250 most recent matching applications.</p></div>
<?php page_footer(); ?>
