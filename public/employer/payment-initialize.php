<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';

$user = require_role('employer');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

verify_csrf();

$reference = '';
$subscriptionId = 0;
$employerId = 0;

try {
    $profileStmt = $pdo->prepare(
        "SELECT ep.verification_status, u.status AS account_status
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
        throw new RuntimeException('Your employer account must be approved before payment.');
    }

    $employerStmt = $pdo->prepare(
        'SELECT id FROM employers WHERE owner_user_id = ? LIMIT 1'
    );
    $employerStmt->execute([(int) $user['id']]);
    $employerId = (int) $employerStmt->fetchColumn();

    if ($employerId < 1) {
        throw new RuntimeException('Your employer company record could not be found.');
    }

    $planId = filter_input(INPUT_POST, 'plan_id', FILTER_VALIDATE_INT);
    $planStmt = $pdo->prepare(
        "SELECT id, code, name, price_ngn
         FROM subscription_plans
         WHERE id = ? AND is_active = 1
         LIMIT 1"
    );
    $planStmt->execute([$planId ?: 0]);
    $plan = $planStmt->fetch();

    if (!$plan || $plan['code'] === 'free') {
        throw new RuntimeException('Please select a valid paid plan.');
    }

    $amountKobo = (int) round((float) $plan['price_ngn'] * 100);
    if ($amountKobo < 100) {
        throw new RuntimeException('The selected plan has an invalid payment amount.');
    }

    $emailStmt = $pdo->prepare('SELECT email FROM users WHERE id = ? LIMIT 1');
    $emailStmt->execute([(int) $user['id']]);
    $email = (string) $emailStmt->fetchColumn();

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('A valid account email is required for checkout.');
    }

    // Serialize checkout creation for this employer and prevent multiple pending requests.
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare('SELECT id FROM employers WHERE id = ? FOR UPDATE');
    $lockStmt->execute([$employerId]);
    if (!$lockStmt->fetchColumn()) {
        throw new RuntimeException('Employer record not found.');
    }

    $pendingStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM employer_subscriptions
         WHERE employer_id = ? AND status = 'pending'"
    );
    $pendingStmt->execute([$employerId]);

    if ((int) $pendingStmt->fetchColumn() > 0) {
        throw new RuntimeException('You already have a pending subscription or payment. Please resolve it before starting another checkout.');
    }

    $reference = 'RW_' . bin2hex(random_bytes(16));

    $subscriptionStmt = $pdo->prepare(
        "INSERT INTO employer_subscriptions (employer_id, plan_id, status)
         VALUES (?, ?, 'pending')"
    );
    $subscriptionStmt->execute([$employerId, (int) $plan['id']]);
    $subscriptionId = (int) $pdo->lastInsertId();

    $paymentStmt = $pdo->prepare(
        "INSERT INTO payment_transactions
         (employer_id, subscription_id, plan_id, reference, amount_kobo, currency, status)
         VALUES (?, ?, ?, ?, ?, 'NGN', 'initiated')"
    );
    $paymentStmt->execute([
        $employerId,
        $subscriptionId,
        (int) $plan['id'],
        $reference,
        $amountKobo,
    ]);

    $pdo->commit();

    $response = paystack_initialize_transaction([
        'email' => $email,
        'amount' => $amountKobo,
        'currency' => 'NGN',
        'reference' => $reference,
        'callback_url' => rtrim((string) (getenv('APP_URL') ?: ''), '/') . '/employer/payment-callback.php',
        'metadata' => [
            'employer_id' => $employerId,
            'subscription_id' => $subscriptionId,
            'plan_id' => (int) $plan['id'],
        ],
    ]);

    $authorizationUrl = $response['data']['authorization_url'] ?? null;
    $returnedReference = (string) ($response['data']['reference'] ?? '');

    if (
        !is_string($authorizationUrl) ||
        !filter_var($authorizationUrl, FILTER_VALIDATE_URL) ||
        strtolower((string) parse_url($authorizationUrl, PHP_URL_HOST)) !== 'checkout.paystack.com' ||
        !hash_equals($reference, $returnedReference)
    ) {
        throw new RuntimeException('Paystack returned an invalid checkout response.');
    }

    $updateStmt = $pdo->prepare(
        "UPDATE payment_transactions
         SET authorization_url = ?, status = 'pending',
             gateway_response = ?
         WHERE reference = ? AND status = 'initiated'"
    );
    $updateStmt->execute([
        $authorizationUrl,
        (string) ($response['message'] ?? 'Transaction initialized'),
        $reference,
    ]);

    if ($updateStmt->rowCount() !== 1) {
        throw new RuntimeException('The payment initialization record could not be updated.');
    }

    header('Location: ' . $authorizationUrl, true, 303);
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // If the local records were committed but gateway initialization failed,
    // close the unpaid request so it cannot block future checkout attempts.
    if ($reference !== '') {
        try {
            $pdo->beginTransaction();
            $pdo->prepare(
                "UPDATE payment_transactions
                 SET status = 'failed', gateway_response = ?
                 WHERE reference = ? AND status IN ('initiated', 'pending')"
            )->execute(['Initialization failed: ' . $exception->getMessage(), $reference]);

            if ($subscriptionId > 0) {
                $pdo->prepare(
                    "UPDATE employer_subscriptions
                     SET status = 'cancelled'
                     WHERE id = ? AND status = 'pending'"
                )->execute([$subscriptionId]);
            }
            $pdo->commit();
        } catch (Throwable $cleanupError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('RemoWork payment cleanup error: ' . $cleanupError->getMessage());
        }
    }

    error_log('RemoWork payment initialization error: ' . $exception->getMessage());
    set_flash('danger', 'Unable to start Paystack checkout. Please try again or contact support.');
    redirect('employer/subscriptions.php');
}
