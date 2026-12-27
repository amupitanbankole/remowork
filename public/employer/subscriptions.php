<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';

$user = require_role('employer');
$pdo = db();

$profileStmt = $pdo->prepare(
    "SELECT ep.*, u.status AS account_status
     FROM employer_profiles ep
     INNER JOIN users u ON u.id = ep.user_id
     WHERE ep.user_id = ?
     LIMIT 1"
);
$profileStmt->execute([(int) $user['id']]);
$profile = $profileStmt->fetch();

if (
    !$profile ||
    $profile['verification_status'] !== 'verified' ||
    $profile['account_status'] !== 'active'
) {
    http_response_code(403);
    page_header('Subscriptions unavailable');
    echo '<div class="alert alert-warning">Subscriptions are available after your employer account is approved.</div>';
    page_footer();
    exit;
}

$ownerStmt = $pdo->prepare('SELECT id FROM employers WHERE owner_user_id = ? LIMIT 1');
$ownerStmt->execute([(int) $user['id']]);
$employerId = (int) $ownerStmt->fetchColumn();

if (!$employerId) {
    $baseSlug = strtolower(trim(
        (string) preg_replace('/[^a-z0-9]+/i', '-', (string) $profile['company_name']),
        '-'
    ));
    $slug = ($baseSlug !== '' ? $baseSlug : 'employer') . '-' . (int) $user['id'];

    $createStmt = $pdo->prepare(
        'INSERT INTO employers
         (owner_user_id, name, slug, website, description, headquarters_country, verification_status)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $createStmt->execute([
        (int) $user['id'],
        $profile['company_name'],
        $slug,
        $profile['website'],
        $profile['company_description'],
        'NG',
        'verified',
    ]);
    $employerId = (int) $pdo->lastInsertId();
}

$current = get_employer_subscription($pdo, $employerId);
$activeJobs = count_employer_active_jobs($pdo, $employerId);

$pendingStmt = $pdo->prepare(
    "SELECT
        es.id,
        es.created_at,
        sp.name,
        sp.price_ngn,
        pt.status AS payment_status,
        pt.reference
     FROM employer_subscriptions es
     INNER JOIN subscription_plans sp ON sp.id = es.plan_id
     LEFT JOIN payment_transactions pt ON pt.subscription_id = es.id
     WHERE es.employer_id = ? AND es.status = 'pending'
     ORDER BY es.created_at DESC
     LIMIT 1"
);
$pendingStmt->execute([$employerId]);
$pending = $pendingStmt->fetch();

$plans = $pdo->query(
    'SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY price_ngn ASC'
)->fetchAll();

page_header('Employer subscriptions');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h2 fw-bold mb-1">Plans and subscriptions</h1>
        <p class="text-secondary mb-0">Choose the job-posting allowance that fits your hiring needs.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= e(app_url('employer/dashboard.php')) ?>">Back to dashboard</a>
</div>

<div class="page-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between gap-3">
        <div>
            <div class="small text-secondary">Your current plan</div>
            <h2 class="h3 fw-bold mb-1"><?= e($current['plan_name']) ?></h2>
            <div class="text-secondary">
                <?= (float) $current['price_ngn'] > 0
                    ? '₦' . number_format((float) $current['price_ngn']) . ' per month'
                    : 'Free plan' ?>
            </div>
        </div>
        <div class="text-md-end">
            <div class="small text-secondary">Active job slots in use</div>
            <div class="h3 fw-bold mb-0">
                <?= number_format($activeJobs) ?> /
                <?= $current['active_job_limit'] === null ? 'Unlimited' : (int) $current['active_job_limit'] ?>
            </div>
            <a href="<?= e(app_url('employer/jobs.php')) ?>">View your vacancies</a>
        </div>
    </div>
    <?php if (!empty($current['ends_at'])): ?>
        <p class="small text-secondary mt-3 mb-0">Current plan expires: <?= e($current['ends_at']) ?></p>
    <?php endif; ?>
</div>

<?php if ($pending): ?>
    <div class="alert alert-warning">
        <strong>Subscription awaiting payment confirmation:</strong>
        <?= e($pending['name']) ?> · ₦<?= number_format((float) $pending['price_ngn']) ?>.
        <?php if ($pending['payment_status']): ?>
            Payment status: <strong><?= e(ucfirst($pending['payment_status'])) ?></strong>.
            Your plan will become active only after RemoWork verifies successful payment with Paystack.
        <?php else: ?>
            This is an older pending plan request without an online payment record.
            Please contact the administrator to have it cancelled before starting a new checkout.
        <?php endif; ?>
    </div>
<?php else: ?>
    <h2 class="h4 fw-bold mb-3">Available plans</h2>
    <div class="row g-3">
        <?php foreach ($plans as $plan): ?>
            <?php if ($plan['code'] === 'free' || $plan['code'] === $current['plan_code']) continue; ?>
            <div class="col-md-4">
                <div class="page-card p-4 h-100 d-flex flex-column">
                    <h3 class="h5 fw-bold"><?= e($plan['name']) ?></h3>
                    <div class="display-6 fw-bold mb-2">
                        ₦<?= number_format((float) $plan['price_ngn']) ?>
                        <span class="fs-6 fw-normal text-secondary"> / <?= (int) $plan['interval_months'] === 1 ? 'month' : (int) $plan['interval_months'] . ' months' ?></span>
                    </div>
                    <p class="text-secondary"><?= e($plan['description'] ?? '') ?></p>
                    <div class="mb-4">
                        <?= $plan['active_job_limit'] === null
                            ? 'Unlimited active jobs'
                            : (int) $plan['active_job_limit'] . ' active jobs' ?>
                    </div>
                    <form method="post" action="<?= e(app_url('employer/payment-initialize.php')) ?>" class="mt-auto">
                        <?= csrf_field() ?>
                        <input type="hidden" name="plan_id" value="<?= (int) $plan['id'] ?>">
                        <button class="btn btn-primary w-100" type="submit">
                            <span class="me-1">Pay with Paystack</span>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="small text-secondary mt-3">
        Payments are processed securely by Paystack. RemoWork activates a paid plan only after server-side payment verification.
    </p>
<?php endif; ?>

<?php page_footer(); ?>
