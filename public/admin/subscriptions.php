<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';

$admin = require_role('admin');
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $subscriptionId = filter_input(INPUT_POST, 'subscription_id', FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');

    if (!$subscriptionId || $action !== 'cancel') {
        $error = 'Only valid subscription cancellation is available here. Paid plans are activated automatically after Paystack verification.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT es.*, sp.name AS plan_name, e.name AS company_name
                 FROM employer_subscriptions es
                 INNER JOIN subscription_plans sp ON sp.id = es.plan_id
                 INNER JOIN employers e ON e.id = es.employer_id
                 WHERE es.id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$subscriptionId]);
            $sub = $stmt->fetch();

            if (!$sub) {
                throw new RuntimeException('Subscription request not found.');
            }
            if (!in_array($sub['status'], ['pending', 'active'], true)) {
                throw new RuntimeException('This subscription is already closed.');
            }

            $pdo->prepare(
                "UPDATE employer_subscriptions
                 SET status = 'cancelled',
                     ends_at = CASE WHEN status = 'active' THEN NOW() ELSE ends_at END
                 WHERE id = ?"
            )->execute([$subscriptionId]);

            $pdo->prepare(
                "UPDATE payment_transactions
                 SET status = 'abandoned'
                 WHERE subscription_id = ? AND status IN ('initiated', 'pending')"
            )->execute([$subscriptionId]);

            $log = $pdo->prepare(
                'INSERT INTO admin_activity_logs
                 (admin_user_id, action, entity_type, entity_id, details, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $log->execute([
                $admin['id'],
                'subscription_cancelled',
                'employer_subscription',
                $subscriptionId,
                json_encode([
                    'company' => $sub['company_name'],
                    'plan' => $sub['plan_name'],
                ], JSON_UNESCAPED_SLASHES),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $pdo->commit();
            set_flash('success', 'Subscription cancelled.');
            redirect('admin/subscriptions.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'The subscription update could not be saved.';
            if (!$exception instanceof RuntimeException) {
                error_log('RemoWork subscription admin error: ' . $exception->getMessage());
            }
        }
    }
}

$rows = $pdo->query(
    "SELECT
        es.id, es.status, es.created_at, es.starts_at, es.ends_at,
        sp.name AS plan_name, sp.price_ngn,
        e.name AS company_name, u.full_name, u.email,
        pt.status AS payment_status, pt.reference, pt.verified_at
     FROM employer_subscriptions es
     INNER JOIN subscription_plans sp ON sp.id = es.plan_id
     INNER JOIN employers e ON e.id = es.employer_id
     LEFT JOIN users u ON u.id = e.owner_user_id
     LEFT JOIN payment_transactions pt ON pt.subscription_id = es.id
     ORDER BY
        CASE es.status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END,
        es.created_at DESC
     LIMIT 300"
)->fetchAll();

$pendingCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM employer_subscriptions WHERE status = 'pending'"
)->fetchColumn();
$activeCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM employer_subscriptions WHERE status = 'active'"
)->fetchColumn();

page_header('Subscription management');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <span class="badge text-bg-dark mb-2">Administrator</span>
        <h1 class="h2 fw-bold mb-1">Subscription management</h1>
        <p class="text-secondary mb-0">Monitor subscription and Paystack payment status. Paid plans are activated only by verified payment processing.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= e(app_url('admin/index.php')) ?>">Back to dashboard</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="page-card p-3">
            <div class="small text-secondary">Pending subscriptions</div>
            <div class="display-6 fw-bold"><?= number_format($pendingCount) ?></div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="page-card p-3">
            <div class="small text-secondary">Active subscriptions</div>
            <div class="display-6 fw-bold"><?= number_format($activeCount) ?></div>
        </div>
    </div>
</div>

<div class="page-card p-3 p-lg-4">
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>Employer</th>
                    <th>Plan</th>
                    <th>Price</th>
                    <th>Subscription</th>
                    <th>Payment</th>
                    <th>Dates</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td>
                        <strong><?= e($row['company_name']) ?></strong>
                        <div class="small text-secondary">
                            <?= e($row['full_name'] ?? '') ?> · <?= e($row['email'] ?? '') ?>
                        </div>
                    </td>
                    <td><?= e($row['plan_name']) ?></td>
                    <td>₦<?= number_format((float) $row['price_ngn']) ?></td>
                    <td>
                        <span class="badge text-bg-<?= $row['status'] === 'active' ? 'success' : ($row['status'] === 'pending' ? 'warning' : 'secondary') ?>">
                            <?= e(ucfirst($row['status'])) ?>
                        </span>
                    </td>
                    <td class="small">
                        <?php if ($row['payment_status']): ?>
                            <span class="badge text-bg-<?= $row['payment_status'] === 'success' ? 'success' : ($row['payment_status'] === 'pending' ? 'warning' : 'secondary') ?>">
                                <?= e(ucfirst($row['payment_status'])) ?>
                            </span>
                            <div class="text-secondary"><?= e($row['reference'] ?? '') ?></div>
                            <?php if ($row['verified_at']): ?>
                                <div class="text-secondary">Verified: <?= e($row['verified_at']) ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-secondary">No online payment record</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-secondary">
                        Requested: <?= e($row['created_at']) ?>
                        <?= $row['starts_at'] ? '<br>From: ' . e($row['starts_at']) : '' ?>
                        <?= $row['ends_at'] ? '<br>Until: ' . e($row['ends_at']) : '' ?>
                    </td>
                    <td class="text-end">
                        <?php if (in_array($row['status'], ['pending', 'active'], true)): ?>
                            <form method="post" onsubmit="return confirm('Cancel this subscription?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="subscription_id" value="<?= (int) $row['id'] ?>">
                                <button class="btn btn-outline-danger btn-sm" name="action" value="cancel" type="submit">Cancel</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="text-center text-secondary py-4">No subscription records yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php page_footer(); ?>
