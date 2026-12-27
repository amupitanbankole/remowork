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
 * Verify Paystack's current Paystack-Signature header.
 *
 * Format: t=<unix timestamp>,v1=<key id>:<hex HMAC-SHA512>
 * The signed message is: timestamp + "." + exact raw request body.
 * During secret rotation Paystack may send multiple v1 signatures; any
 * matching signature is accepted. The legacy header remains supported
 * temporarily while the standard secret key is still configured.
 */
function paystack_webhook_signature_valid(string $rawBody, string $signature, ?string $legacySignature = null): bool
{
    if ($rawBody === '') {
        return false;
    }

    $signingSecret = getenv('PAYSTACK_WEBHOOK_SECRET') ?: '';
    if ($signature !== '' && $signingSecret !== '') {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signature) as $part) {
            $part = trim($part);
            if (str_starts_with($part, 't=')) {
                $timestamp = substr($part, 2);
                continue;
            }
            if (str_starts_with($part, 'v1=')) {
                $value = substr($part, 3);
                $separator = strpos($value, ':');
                if ($separator === false) {
                    continue;
                }
                $keyId = substr($value, 0, $separator);
                $hex = substr($value, $separator + 1);
                if (preg_match('/^whk_[A-Za-z0-9_-]+$/', $keyId)
                    && preg_match('/^[a-f0-9]{128}$/i', $hex)) {
                    $signatures[] = strtolower($hex);
                }
            }
        }

        if ($timestamp !== null
            && ctype_digit($timestamp)
            && abs(time() - (int) $timestamp) <= 300
            && $signatures !== []) {
            $message = $timestamp . '.' . $rawBody;
            $expected = hash_hmac('sha512', $message, $signingSecret);
            foreach ($signatures as $candidate) {
                if (hash_equals($expected, $candidate)) {
                    return true;
                }
            }
        }
    }

    // Backward compatibility: use the old header only when supplied.
    if ($legacySignature !== null && $legacySignature !== '') {
        $expectedLegacy = hash_hmac('sha512', $rawBody, paystack_secret_key());
        return hash_equals($expectedLegacy, $legacySignature);
    }

    return false;
}
