<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';

$user = require_role('employer');
$reference = $_GET['reference'] ?? '';

if (!is_string($reference) || $reference === '' || strlen($reference) > 100) {
    set_flash('danger', 'The payment reference is missing or invalid.');
    redirect('employer/subscriptions.php');
}

$pdo = db();

try {
    // Confirm that this reference belongs to the signed-in employer before
    // asking Paystack to verify it.
    $ownerStmt = $pdo->prepare(
        "SELECT pt.reference
         FROM payment_transactions pt
         INNER JOIN employers e ON e.id = pt.employer_id
         WHERE pt.reference = ? AND e.owner_user_id = ?
         LIMIT 1"
    );
    $ownerStmt->execute([$reference, (int) $user['id']]);

    if (!$ownerStmt->fetchColumn()) {
        http_response_code(404);
        exit('Payment reference not found.');
    }

    $result = reconcile_paystack_payment($pdo, $reference);

    if ($result['status'] === 'success') {
        set_flash(
            'success',
            $result['already_processed']
                ? 'Your payment was already confirmed. Your subscription is active.'
                : 'Payment verified successfully. Your subscription is now active.'
        );
    } elseif ($result['status'] === 'verified_subscription_closed') {
        set_flash(
            'warning',
            'Paystack confirmed the payment, but this subscription request was already closed. Please contact support and provide your payment reference.'
        );
    } else {
        set_flash(
            'warning',
            'Paystack has not confirmed this payment as successful. Your subscription has not been activated. You can refresh this page later to check again.'
        );
    }
} catch (Throwable $exception) {
    error_log('RemoWork payment callback error: ' . $exception->getMessage());
    set_flash(
        'danger',
        'We could not verify the payment right now. No subscription has been activated. Please check again shortly.'
    );
}

redirect('employer/subscriptions.php');
