<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';
$admin = require_role('admin');
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $profileId = filter_input(INPUT_POST, 'profile_id', FILTER_VALIDATE_INT);
    $action = (string)($_POST['action'] ?? '');

    if (!$profileId || !in_array($action, ['approve', 'reject'], true)) {
        $error = 'The requested review action is invalid.';
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT ep.id, ep.user_id, ep.company_name, ep.verification_status, u.status AS user_status
                 FROM employer_profiles ep
                 INNER JOIN users u ON u.id = ep.user_id
                 WHERE ep.id = ? AND u.role = 'employer'
                 FOR UPDATE"
            );
            $stmt->execute([$profileId]);
            $employer = $stmt->fetch();

            if (!$employer) {
                throw new RuntimeException('The employer account could not be found.');
            }

            $newVerification = $action === 'approve' ? 'verified' : 'rejected';
            $newUserStatus = $action === 'approve' ? 'active' : 'pending';

            $updateProfile = $pdo->prepare('UPDATE employer_profiles SET verification_status = ? WHERE id = ?');
            $updateProfile->execute([$newVerification, $profileId]);

            $updateUser = $pdo->prepare('UPDATE users SET status = ? WHERE id = ?');
            $updateUser->execute([$newUserStatus, $employer['user_id']]);

            $log = $pdo->prepare(
                'INSERT INTO admin_activity_logs (admin_user_id, action, entity_type, entity_id, details, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $log->execute([
                $admin['id'],
                $action === 'approve' ? 'employer_approved' : 'employer_rejected',
                'employer_profile',
                $profileId,
                json_encode(['company_name' => $employer['company_name']], JSON_UNESCAPED_SLASHES),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $pdo->commit();
            set_flash('success', $action === 'approve'
                ? $employer['company_name'] . ' has been approved. The employer can now access approved features.'
                : $employer['company_name'] . ' has been rejected. The account remains pending and can be reviewed again.');
            redirect('admin/employers.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'The review action could not be saved. Please try again.';
            if (!$ex instanceof RuntimeException) {
                error_log($ex->getMessage());
            }
        }
    }
}

$filter = (string)($_GET['status'] ?? 'pending');
$allowedFilters = ['pending', 'verified', 'rejected', 'all'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'pending';
}

$sql = "SELECT ep.id AS profile_id, ep.company_name, ep.website, ep.verification_status,
               ep.created_at, u.id AS user_id, u.full_name, u.email, u.status AS user_status
        FROM employer_profiles ep
        INNER JOIN users u ON u.id = ep.user_id
        WHERE u.role = 'employer'";
$params = [];
if ($filter !== 'all') {
    $sql .= ' AND ep.verification_status = ?';
    $params[] = $filter;
}
$sql .= " ORDER BY CASE ep.verification_status WHEN 'pending' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END, ep.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employers = $stmt->fetchAll();

$counts = $pdo->query(
    "SELECT
       SUM(verification_status = 'pending') AS pending_count,
       SUM(verification_status = 'verified') AS verified_count,
       SUM(verification_status = 'rejected') AS rejected_count
     FROM employer_profiles"
)->fetch() ?: [];

page_header('Employer approvals');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><span class="badge text-bg-dark mb-2">Administrator</span><h1 class="h2 fw-bold mb-1">Employer approvals</h1><p class="text-secondary mb-0">Review employer organisations before enabling job publishing.</p></div>
  <a class="btn btn-outline-secondary" href="<?= e(app_url('admin/index.php')) ?>">Back to dashboard</a>
</div>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<div class="row g-3 mb-4">
  <?php foreach ([['Awaiting review', (int)($counts['pending_count'] ?? 0)], ['Approved', (int)($counts['verified_count'] ?? 0)], ['Rejected', (int)($counts['rejected_count'] ?? 0)]] as [$label, $count]): ?>
    <div class="col-6 col-lg-4"><div class="page-card p-3 h-100"><div class="small text-secondary"><?= e($label) ?></div><div class="display-6 fw-bold"><?= number_format($count) ?></div></div></div>
  <?php endforeach; ?>
</div>
<div class="page-card p-3 p-lg-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="h5 fw-bold mb-0">Employer accounts</h2>
    <div class="btn-group btn-group-sm" role="group" aria-label="Filter employers">
      <?php foreach (['pending'=>'Pending','verified'=>'Approved','rejected'=>'Rejected','all'=>'All'] as $key=>$label): ?>
        <a class="btn btn-<?= $filter === $key ? 'primary' : 'outline-primary' ?>" href="<?= e(app_url('admin/employers.php?status='.$key)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Organisation</th><th>Contact</th><th>Status</th><th>Registered</th><th class="text-end">Action</th></tr></thead>
      <tbody>
      <?php foreach ($employers as $employer): ?>
        <tr>
          <td><strong><?= e($employer['company_name']) ?></strong>
            <?php if ($employer['website']): ?><div class="small"><a href="<?= e($employer['website']) ?>" target="_blank" rel="noopener noreferrer"><?= e($employer['website']) ?></a></div><?php endif; ?>
          </td>
          <td><?= e($employer['full_name']) ?><div class="small text-secondary"><?= e($employer['email']) ?></div></td>
          <td><span class="badge text-bg-<?= $employer['verification_status']==='verified'?'success':($employer['verification_status']==='pending'?'warning':'danger') ?>"><?= e(ucfirst($employer['verification_status'])) ?></span></td>
          <td class="small text-secondary"><?= e($employer['created_at']) ?></td>
          <td class="text-end">
            <div class="d-inline-flex flex-wrap gap-2 justify-content-end">
              <?php if ($employer['verification_status'] !== 'verified'): ?>
                <form method="post" onsubmit="return confirm('Approve this employer and activate the account?')">
                  <?= csrf_field() ?><input type="hidden" name="profile_id" value="<?= (int)$employer['profile_id'] ?>">
                  <button class="btn btn-success btn-sm" name="action" value="approve" type="submit">Approve</button>
                </form>
              <?php endif; ?>
              <?php if ($employer['verification_status'] !== 'rejected'): ?>
                <form method="post" onsubmit="return confirm('Reject this employer application?')">
                  <?= csrf_field() ?><input type="hidden" name="profile_id" value="<?= (int)$employer['profile_id'] ?>">
                  <button class="btn btn-outline-danger btn-sm" name="action" value="reject" type="submit">Reject</button>
                </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$employers): ?><tr><td colspan="5" class="text-center text-secondary py-4">No employer accounts found for this filter.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php page_footer(); ?>
