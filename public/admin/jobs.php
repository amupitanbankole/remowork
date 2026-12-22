<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';
$admin = require_role('admin');
$pdo = db();
$error = '';

function moderation_status_label(string $status): string
{
    return match ($status) {
        'published' => 'Published',
        'pending' => 'Pending review',
        'rejected' => 'Rejected',
        'expired' => 'Expired',
        'draft' => 'Draft',
        default => ucfirst($status),
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
    $action = (string)($_POST['action'] ?? '');
    $reason = trim((string)($_POST['reason'] ?? ''));

    if (!$jobId || !in_array($action, ['publish', 'reject'], true)) {
        $error = 'The requested moderation action is invalid.';
    } elseif ($action === 'reject' && $reason === '') {
        $error = 'Please provide a reason when rejecting a vacancy.';
    } elseif (mb_strlen($reason) > 500) {
        $error = 'The moderation reason cannot exceed 500 characters.';
    } else {
        try {
            $pdo->beginTransaction();
            $jobStmt = $pdo->prepare(
                "SELECT j.id, j.title, j.status, j.employer_id, e.name AS company_name,
                        e.owner_user_id, e.verification_status AS employer_record_status
                 FROM jobs j
                 INNER JOIN employers e ON e.id = j.employer_id
                 WHERE j.id = ?
                 FOR UPDATE"
            );
            $jobStmt->execute([$jobId]);
            $job = $jobStmt->fetch();

            if (!$job) {
                throw new RuntimeException('The vacancy could not be found.');
            }

            $oldStatus = $job['status'];
            if ($action === 'publish') {
                if (!in_array($oldStatus, ['pending', 'rejected', 'draft'], true)) {
                    throw new RuntimeException('Only pending, rejected or draft vacancies can be published.');
                }
                $accountStmt = $pdo->prepare(
                    "SELECT u.status AS user_status, ep.verification_status AS profile_status
                     FROM users u
                     INNER JOIN employer_profiles ep ON ep.user_id = u.id
                     WHERE u.id = ? AND u.role = 'employer'
                     FOR UPDATE"
                );
                $accountStmt->execute([$job['owner_user_id']]);
                $account = $accountStmt->fetch();
                if (
                    !$job['owner_user_id'] ||
                    !$account ||
                    $account['user_status'] !== 'active' ||
                    $account['profile_status'] !== 'verified' ||
                    $job['employer_record_status'] !== 'verified'
                ) {
                    throw new RuntimeException('This employer is not currently approved and active. Approve the employer account before publishing its vacancy.');
                }
                $newStatus = 'published';
                $publishedAt = date('Y-m-d H:i:s');
                $update = $pdo->prepare('UPDATE jobs SET status = ?, published_at = ?, last_verified_at = ? WHERE id = ?');
                $update->execute([$newStatus, $publishedAt, $publishedAt, $jobId]);
                $actionName = 'job_published';
                $flashMessage = 'The vacancy has been published.';
            } else {
                if (!in_array($oldStatus, ['pending', 'published', 'draft'], true)) {
                    throw new RuntimeException('This vacancy cannot be rejected from its current status.');
                }
                $newStatus = 'rejected';
                $update = $pdo->prepare('UPDATE jobs SET status = ?, published_at = NULL WHERE id = ?');
                $update->execute([$newStatus, $jobId]);
                $actionName = 'job_rejected';
                $flashMessage = 'The vacancy has been rejected.';
            }

            $history = $pdo->prepare(
                'INSERT INTO job_status_history (job_id, old_status, new_status, reason, checked_by)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $history->execute([$jobId, $oldStatus, $newStatus, $reason !== '' ? $reason : null, $admin['id']]);

            $log = $pdo->prepare(
                'INSERT INTO admin_activity_logs (admin_user_id, action, entity_type, entity_id, details, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $log->execute([
                $admin['id'],
                $actionName,
                'job',
                $jobId,
                json_encode([
                    'title' => $job['title'],
                    'company' => $job['company_name'],
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'reason' => $reason,
                ], JSON_UNESCAPED_SLASHES),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $pdo->commit();
            set_flash('success', $flashMessage);
            redirect('admin/jobs.php?status=' . rawurlencode((string)($_POST['return_status'] ?? 'pending')));
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'The moderation action could not be saved. Please try again.';
            if (!$ex instanceof RuntimeException) {
                error_log($ex->getMessage());
            }
        }
    }
}

$filter = (string)($_GET['status'] ?? 'pending');
$filters = ['pending', 'published', 'rejected', 'all'];
if (!in_array($filter, $filters, true)) {
    $filter = 'pending';
}
$selectedId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;

$counts = $pdo->query(
    "SELECT
       SUM(status = 'pending') AS pending_count,
       SUM(status = 'published') AS published_count,
       SUM(status = 'rejected') AS rejected_count
     FROM jobs"
)->fetch() ?: [];

$detail = null;
if ($selectedId) {
    $detailStmt = $pdo->prepare(
        "SELECT j.*, e.name AS company_name, e.website AS company_website,
                u.full_name AS employer_contact, u.email AS employer_email,
                c.name AS category_name,
                CASE WHEN j.remote_scope = 'worldwide' OR EXISTS (SELECT 1 FROM job_countries jc WHERE jc.job_id = j.id AND jc.country_code = 'NG' AND jc.eligibility_type = 'eligible') THEN 1 ELSE 0 END AS accepts_ng
         FROM jobs j
         INNER JOIN employers e ON e.id = j.employer_id
         LEFT JOIN users u ON u.id = e.owner_user_id
         LEFT JOIN categories c ON c.id = j.category_id
         WHERE j.id = ?"
    );
    $detailStmt->execute([$selectedId]);
    $detail = $detailStmt->fetch() ?: null;
}

$sql = "SELECT j.id, j.title, j.status, j.remote_scope, j.employment_type, j.created_at,
               j.salary_min, j.salary_max, j.salary_currency, j.salary_period,
               e.name AS company_name, u.status AS employer_user_status,
               ep.verification_status AS employer_profile_status
        FROM jobs j
        INNER JOIN employers e ON e.id = j.employer_id
        LEFT JOIN users u ON u.id = e.owner_user_id
        LEFT JOIN employer_profiles ep ON ep.user_id = e.owner_user_id";
$params = [];
if ($filter !== 'all') {
    $sql .= ' WHERE j.status = ?';
    $params[] = $filter;
}
$sql .= " ORDER BY CASE j.status WHEN 'pending' THEN 0 WHEN 'published' THEN 1 WHEN 'rejected' THEN 2 ELSE 3 END, j.created_at DESC LIMIT 100";
$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$jobs = $listStmt->fetchAll();

$history = [];
if ($selectedId && $detail) {
    $historyStmt = $pdo->prepare(
        'SELECT h.old_status, h.new_status, h.reason, h.created_at, u.full_name AS admin_name
         FROM job_status_history h
         LEFT JOIN users u ON u.id = h.checked_by
         WHERE h.job_id = ? ORDER BY h.created_at DESC, h.id DESC LIMIT 20'
    );
    $historyStmt->execute([$selectedId]);
    $history = $historyStmt->fetchAll();
}

page_header('Job moderation');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><span class="badge text-bg-dark mb-2">Administrator</span><h1 class="h2 fw-bold mb-1">Job moderation</h1><p class="text-secondary mb-0">Review employer-submitted vacancies before they go live.</p></div>
  <a class="btn btn-outline-secondary" href="<?= e(app_url('admin/index.php')) ?>">Back to dashboard</a>
</div>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<div class="row g-3 mb-4">
  <?php foreach ([['Pending review', (int)($counts['pending_count'] ?? 0)], ['Published', (int)($counts['published_count'] ?? 0)], ['Rejected', (int)($counts['rejected_count'] ?? 0)]] as [$label, $count]): ?>
    <div class="col-6 col-lg-4"><div class="page-card p-3 h-100"><div class="small text-secondary"><?= e($label) ?></div><div class="display-6 fw-bold"><?= number_format($count) ?></div></div></div>
  <?php endforeach; ?>
</div>

<?php if ($selectedId): ?>
  <?php if (!$detail): ?>
    <div class="alert alert-warning">The requested vacancy was not found.</div>
  <?php else: ?>
    <div class="page-card p-4 mb-4">
      <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div><div class="small text-secondary"><?= e($detail['company_name']) ?></div><h2 class="h4 fw-bold mb-1"><?= e($detail['title']) ?></h2></div>
        <span class="badge text-bg-<?= $detail['status'] === 'published' ? 'success' : ($detail['status'] === 'rejected' ? 'danger' : 'warning') ?> align-self-start"><?= e(moderation_status_label($detail['status'])) ?></span>
      </div>
      <div class="row g-3 small mb-3">
        <div class="col-md-3"><strong>Employment:</strong> <?= e(str_replace('_', ' ', ucfirst($detail['employment_type']))) ?></div>
        <div class="col-md-3"><strong>Experience:</strong> <?= e(ucfirst($detail['experience_level'])) ?></div>
        <div class="col-md-3"><strong>Remote scope:</strong> <?= e(str_replace('_', ' ', ucfirst($detail['remote_scope']))) ?></div>
        <div class="col-md-3"><strong>Nigeria eligibility:</strong> <?= (int)$detail['accepts_ng'] === 1 ? 'Confirmed by employer' : 'Not confirmed' ?></div>
        <div class="col-md-3"><strong>Category:</strong> <?= e($detail['category_name'] ?? 'Uncategorised') ?></div>
        <div class="col-md-6"><strong>Employer contact:</strong> <?= e($detail['employer_contact'] ?? 'Not available') ?> · <?= e($detail['employer_email'] ?? '') ?></div>
        <div class="col-md-6"><strong>Application link:</strong> <a href="<?= e($detail['application_url']) ?>" target="_blank" rel="noopener noreferrer">Open application page</a></div>
        <div class="col-md-6"><strong>Employer website:</strong> <?php if ($detail['company_website']): ?><a href="<?= e($detail['company_website']) ?>" target="_blank" rel="noopener noreferrer"><?= e($detail['company_website']) ?></a><?php else: ?>Not provided<?php endif; ?></div>
        <div class="col-md-6"><strong>Salary:</strong> <?php if ($detail['salary_min'] !== null || $detail['salary_max'] !== null): ?><?= e($detail['salary_currency'] ?? '') ?> <?= e($detail['salary_min'] ?? '—') ?> – <?= e($detail['salary_max'] ?? '—') ?> / <?= e($detail['salary_period'] ?? '') ?><?php else: ?>Not disclosed<?php endif; ?></div>
      </div>
      <hr>
      <h3 class="h6 fw-bold">Job description</h3>
      <div class="job-description"><?= nl2br(e($detail['description'])) ?></div>
      <hr>
      <?php if (in_array($detail['status'], ['pending', 'rejected', 'draft'], true)): ?>
        <form method="post" class="row g-3 align-items-end">
          <?= csrf_field() ?>
          <input type="hidden" name="job_id" value="<?= (int)$detail['id'] ?>">
          <input type="hidden" name="return_status" value="<?= e($filter) ?>">
          <div class="col-12"><label class="form-label" for="reason">Moderation note (required for rejection, max 500 characters)</label><textarea class="form-control" id="reason" name="reason" rows="2" maxlength="500" placeholder="Explain any issue or the reason for rejection"></textarea></div>
          <div class="col-auto"><button class="btn btn-success" type="submit" name="action" value="publish" onclick="return confirm('Publish this vacancy?')">Approve and publish</button></div>
          <div class="col-auto"><button class="btn btn-outline-danger" type="submit" name="action" value="reject" onclick="if (!document.getElementById('reason').value.trim()) { alert('Enter a rejection reason first.'); return false; } return confirm('Reject this vacancy?')">Reject vacancy</button></div>
        </form>
      <?php elseif ($detail['status'] === 'published'): ?>
        <form method="post" class="row g-3 align-items-end">
          <?= csrf_field() ?><input type="hidden" name="job_id" value="<?= (int)$detail['id'] ?>"><input type="hidden" name="return_status" value="<?= e($filter) ?>">
          <div class="col-12"><label class="form-label" for="reason">Reason for taking this listing down *</label><textarea class="form-control" id="reason" name="reason" rows="2" maxlength="500" required></textarea></div>
          <div class="col-auto"><button class="btn btn-outline-danger" type="submit" name="action" value="reject" onclick="return confirm('Remove this published vacancy and mark it rejected?')">Remove / reject listing</button></div>
        </form>
      <?php endif; ?>
    </div>
    <div class="page-card p-4 mb-4">
      <h3 class="h5 fw-bold mb-3">Moderation history</h3>
      <?php if (!$history): ?><p class="text-secondary mb-0">No moderation actions recorded yet.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Change</th><th>Reason / note</th><th>Administrator</th><th>Date</th></tr></thead><tbody>
        <?php foreach ($history as $item): ?><tr><td><?= e($item['old_status'] ?? 'New') ?> → <strong><?= e($item['new_status']) ?></strong></td><td><?= e($item['reason'] ?? '—') ?></td><td><?= e($item['admin_name'] ?? 'Former admin') ?></td><td><?= e($item['created_at']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<div class="page-card p-3 p-lg-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="h5 fw-bold mb-0">Submitted vacancies</h2>
    <div class="btn-group btn-group-sm" role="group" aria-label="Filter jobs">
      <?php foreach (['pending'=>'Pending','published'=>'Published','rejected'=>'Rejected','all'=>'All'] as $key=>$label): ?>
        <a class="btn btn-<?= $filter === $key ? 'primary' : 'outline-primary' ?>" href="<?= e(app_url('admin/jobs.php?status='.$key)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Vacancy</th><th>Employer</th><th>Eligibility</th><th>Employer status</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($jobs as $job): ?>
      <tr>
        <td><strong><?= e($job['title']) ?></strong><div class="small text-secondary"><?= e(str_replace('_', ' ', ucfirst($job['employment_type']))) ?></div></td>
        <td><?= e($job['company_name']) ?></td>
        <td><?= e(str_replace('_', ' ', ucfirst($job['remote_scope']))) ?></td>
        <td><span class="badge text-bg-<?= $job['employer_profile_status'] === 'verified' && $job['employer_user_status'] === 'active' ? 'success' : 'warning' ?>"><?= e($job['employer_profile_status'] ?? 'unlinked') ?> / <?= e($job['employer_user_status'] ?? 'unknown') ?></span></td>
        <td><span class="badge text-bg-<?= $job['status'] === 'published' ? 'success' : ($job['status'] === 'rejected' ? 'danger' : 'warning') ?>"><?= e(moderation_status_label($job['status'])) ?></span></td>
        <td class="small text-secondary"><?= e($job['created_at']) ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(app_url('admin/jobs.php?status='.$filter.'&id='.(int)$job['id'])) ?>">Review</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$jobs): ?><tr><td colspan="7" class="text-center text-secondary py-4">No vacancies found for this filter.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <p class="small text-secondary mb-0">Showing up to 100 most recent vacancies. Review the application URL and Nigeria eligibility before publishing.</p>
</div>
<?php page_footer(); ?>
