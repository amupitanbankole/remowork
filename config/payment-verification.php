<?php
declare(strict_types=1);

/**
 * Payment reconciliation shared by the browser callback and Paystack webhook.
 * A subscription is activated only after Paystack's verify endpoint confirms
 * the reference, successful status, NGN currency and exact expected amount.
 */

function reconcile_paystack_payment(PDO $pdo, string $reference): array
{
    if ($reference === '' || strlen($reference) > 100) {
        throw new InvalidArgumentException('Invalid payment reference.');
    }

    $verified = paystack_verify_transaction($reference);
    $data = $verified['data'] ?? null;

    if (!is_array($data)) {
        throw new RuntimeException('Paystack verification returned incomplete transaction data.');
    }

    $gatewayReference = (string) ($data['reference'] ?? '');
    $gatewayStatus = (string) ($data['status'] ?? '');
    $gatewayAmount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_INT);
    $gatewayCurrency = strtoupper((string) ($data['currency'] ?? ''));
    $gatewayId = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            "SELECT
                pt.id AS payment_id,
                pt.employer_id,
                pt.subscription_id,
                pt.plan_id,
                pt.reference,
                pt.amount_kobo,
                pt.currency,
                pt.status AS payment_status,
                es.status AS subscription_status,
                sp.interval_months
             FROM payment_transactions pt
             INNER JOIN employer_subscriptions es ON es.id = pt.subscription_id
             INNER JOIN subscription_plans sp ON sp.id = pt.plan_id
             WHERE pt.reference = ?
             FOR UPDATE"
        );
        $stmt->execute([$reference]);
        $payment = $stmt->fetch();

        if (!$payment) {
            throw new RuntimeException('Payment reference was not found.');
        }

        if ($payment['payment_status'] === 'success' && $payment['subscription_status'] === 'active') {
            $pdo->commit();
            return ['status' => 'success', 'already_processed' => true];
        }

        $matches = hash_equals((string) $payment['reference'], $gatewayReference)
            && $gatewayStatus === 'success'
            && $gatewayAmount !== false
            && (int) $gatewayAmount === (int) $payment['amount_kobo']
            && $gatewayCurrency === (string) $payment['currency']
            && $gatewayCurrency === 'NGN'
            && $gatewayId !== false
            && (int) $gatewayId > 0;

        if (!$matches) {
            if ($gatewayStatus !== 'success') {
                $newStatus = in_array($gatewayStatus, ['abandoned', 'failed'], true)
                    ? $gatewayStatus
                    : 'pending';
                $pdo->prepare(
                    "UPDATE payment_transactions
                     SET status = ?, gateway_response = ?
                     WHERE id = ? AND status <> 'success'"
                )->execute([
                    $newStatus,
                    'Paystack verification status: ' . substr($gatewayStatus, 0, 100),
                    (int) $payment['payment_id'],
                ]);

                if (in_array($gatewayStatus, ['abandoned', 'failed'], true)
                    && $payment['subscription_status'] === 'pending') {
                    $pdo->prepare(
                        "UPDATE employer_subscriptions SET status = 'cancelled'
                         WHERE id = ? AND status = 'pending'"
                    )->execute([(int) $payment['subscription_id']]);
                }
            } else {
                $pdo->prepare(
                    "UPDATE payment_transactions
                     SET status = 'failed', gateway_response = ?
                     WHERE id = ? AND status <> 'success'"
                )->execute([
                    'Verification mismatch: reference, amount, currency or transaction ID did not match.',
                    (int) $payment['payment_id'],
                ]);
            }

            $pdo->commit();
            return ['status' => 'not_verified', 'already_processed' => false];
        }

        if ($payment['subscription_status'] !== 'pending') {
            $pdo->prepare(
                "UPDATE payment_transactions
                 SET status = 'success', paystack_transaction_id = ?,
                     verified_at = NOW(), gateway_response = ?
                 WHERE id = ?"
            )->execute([
                (int) $gatewayId,
                'Payment verified, but the related subscription is no longer pending; administrator review required.',
                (int) $payment['payment_id'],
            ]);
            $pdo->commit();
            return ['status' => 'verified_subscription_closed', 'already_processed' => false];
        }

        $months = max(1, (int) $payment['interval_months']);

        // Close any previous active plan before activating the verified plan.
        $pdo->prepare(
            "UPDATE employer_subscriptions
             SET status = 'cancelled', ends_at = NOW()
             WHERE employer_id = ? AND status = 'active'"
        )->execute([(int) $payment['employer_id']]);

        $pdo->prepare(
            "UPDATE employer_subscriptions
             SET status = 'active',
                 starts_at = NOW(),
                 ends_at = DATE_ADD(NOW(), INTERVAL {$months} MONTH),
                 activated_by = NULL,
                 admin_note = 'Activated automatically after successful Paystack verification.'
             WHERE id = ? AND status = 'pending'"
        )->execute([(int) $payment['subscription_id']]);

        $pdo->prepare(
            "UPDATE payment_transactions
             SET status = 'success',
                 paystack_transaction_id = ?,
                 verified_at = NOW(),
                 gateway_response = ?
             WHERE id = ?"
        )->execute([
            (int) $gatewayId,
            'Paystack transaction verified successfully.',
            (int) $payment['payment_id'],
        ]);

        $pdo->commit();
        return ['status' => 'success', 'already_processed' => false];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/**
 * Verify Paystack's legacy x-paystack-signature HMAC-SHA512 header
 * against the exact raw request body.
 */
function paystack_webhook_signature_valid(string $rawBody, string $signature): bool
{
    if ($rawBody === '' || $signature === '') {
        return false;
    }

    $expected = hash_hmac('sha512', $rawBody, paystack_secret_key());
    return hash_equals($expected, $signature);
}
