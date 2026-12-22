<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$admin = require_role('admin');
$pdo = db();
$stats = [
 'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
 'employees' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='employee'")->fetchColumn(),
 'employers' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='employer'")->fetchColumn(),
 'pending_employers' => (int)$pdo->query("SELECT COUNT(*) FROM employer_profiles WHERE verification_status='pending'")->fetchColumn(),
 'jobs' => (int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
 'pending_jobs' => (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status='pending'")->fetchColumn(),
 'categories' => (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
];
$recent = $pdo->query('SELECT id,full_name,email,role,status,created_at FROM users ORDER BY id DESC LIMIT 10')->fetchAll();
page_header('Admin dashboard');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
 <div><span class="badge text-bg-dark mb-2">Administrator</span><h1 class="h2 fw-bold mb-1">Platform overview</h1><p class="text-secondary mb-0">Manage RemoWork accounts and monitor platform activity.</p></div>
 <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="<?= e(app_url('admin/employers.php')) ?>">Review employer applications</a><a class="btn btn-outline-primary" href="<?= e(app_url('admin/applications.php')) ?>">Application oversight</a><a class="btn btn-outline-primary" href="<?= e(app_url('admin/subscriptions.php')) ?>">Manage subscriptions</a><a class="btn btn-primary" href="<?= e(app_url('admin/jobs.php')) ?>">Moderate jobs (<?= number_format($stats['pending_jobs']) ?> pending)</a></div>
</div>
<div class="row g-3 mb-4">
<?php foreach ([['Total users',$stats['users']],['Employees',$stats['employees']],['Employers',$stats['employers']],['Pending employer reviews',$stats['pending_employers']],['Jobs',$stats['jobs']],['Pending job reviews',$stats['pending_jobs']],['Categories',$stats['categories']]] as [$label,$value]): ?>
<div class="col-6 col-lg-4"><div class="page-card p-3 h-100"><div class="small text-secondary"><?= e($label) ?></div><div class="display-6 fw-bold"><?= number_format($value) ?></div></div></div>
<?php endforeach; ?>
</div>
<div class="page-card p-4"><h2 class="h5 fw-bold mb-3">Recently registered users</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th></tr></thead><tbody>
<?php foreach ($recent as $row): ?><tr><td><?= e($row['full_name']) ?></td><td><?= e($row['email']) ?></td><td><?= e(ucfirst($row['role'])) ?></td><td><span class="badge text-bg-<?= $row['status']==='active'?'success':($row['status']==='pending'?'warning':'secondary') ?>"><?= e($row['status']) ?></span></td><td><?= e($row['created_at']) ?></td></tr><?php endforeach; ?>
<?php if (!$recent): ?><tr><td colspan="5" class="text-secondary">No users registered yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php page_footer(); ?>