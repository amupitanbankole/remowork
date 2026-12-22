<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user = require_role('employer');
$pdo = db();
$owner = $pdo->prepare('SELECT id FROM employers WHERE owner_user_id = ?');
$owner->execute([$user['id']]);
$employerId = $owner->fetchColumn();
$jobs = [];
if ($employerId) {
    $stmt = $pdo->prepare(
        'SELECT j.id, j.title, j.status, j.created_at, j.salary_min, j.salary_max, j.salary_currency,
                j.salary_period, c.name AS category_name
         FROM jobs j LEFT JOIN categories c ON c.id = j.category_id
         WHERE j.employer_id = ? ORDER BY j.created_at DESC'
    );
    $stmt->execute([$employerId]);
    $jobs = $stmt->fetchAll();
}
page_header('My job listings');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
 <div><h1 class="h2 fw-bold mb-1">My job listings</h1><p class="text-secondary mb-0">Track vacancies submitted by your organisation.</p></div>
 <a class="btn btn-primary" href="<?= e(app_url('employer/job-create.php')) ?>">Post a job</a>
</div>
<div class="page-card p-3 p-lg-4"><div class="table-responsive"><table class="table align-middle">
<thead><tr><th>Job title</th><th>Category</th><th>Salary</th><th>Status</th><th>Submitted</th></tr></thead><tbody>
<?php foreach ($jobs as $job): ?>
<tr><td class="fw-semibold"><?= e($job['title']) ?></td><td><?= e($job['category_name'] ?? 'Uncategorised') ?></td>
<td><?php if ($job['salary_min'] !== null || $job['salary_max'] !== null): ?><?= e($job['salary_currency'] ?? '') ?> <?= e($job['salary_min'] ?? '—') ?> – <?= e($job['salary_max'] ?? '—') ?> / <?= e($job['salary_period'] ?? '') ?><?php else: ?>Not disclosed<?php endif; ?></td>
<td><span class="badge text-bg-<?= $job['status']==='published'?'success':($job['status']==='rejected'?'danger':($job['status']==='pending'?'warning':'secondary')) ?>"><?= e(ucfirst($job['status'])) ?></span></td>
<td class="small text-secondary"><?= e($job['created_at']) ?></td></tr>
<?php endforeach; ?>
<?php if (!$jobs): ?><tr><td colspan="5" class="text-center text-secondary py-4">You have not submitted any vacancies yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php page_footer(); ?>