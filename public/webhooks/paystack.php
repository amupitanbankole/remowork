<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$rawBody = file_get_contents('php://input');
$signature = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');

try {
    if (!is_string($rawBody) || !paystack_webhook_signature_valid($rawBody, $signature)) {
        http_response_code(401);
        exit;
    }

    $event = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($event)) {
        http_response_code(400);
        exit;
    }

    // Only charge.success can activate a subscription. The webhook payload
    // itself is not trusted for the amount/status; the API is queried again.
    if (($event['event'] ?? '') !== 'charge.success') {
        http_response_code(200);
        echo 'Ignored';
        exit;
    }

    $reference = $event['data']['reference'] ?? '';
    if (!is_string($reference) || $reference === '' || strlen($reference) > 100) {
        http_response_code(400);
        exit;
    }

    $pdo = db();
    $eventKey = hash('sha256', $rawBody);

    try {
        $insert = $pdo->prepare(
            'INSERT INTO payment_webhook_events
             (event_key, event_type, payload)
             VALUES (?, ?, ?)'
        );
        $insert->execute([$eventKey, 'charge.success', $rawBody]);
    } catch (PDOException $exception) {
        // A duplicate payload/event has already been accepted.
        if (($exception->errorInfo[1] ?? null) === 1062) {
            http_response_code(200);
            echo 'Already received';
            exit;
        }
        throw $exception;
    }

    // Always verify directly with Paystack before updating a subscription.
    reconcile_paystack_payment($pdo, $reference);

    $processed = $pdo->prepare(
        'UPDATE payment_webhook_events SET processed_at = NOW() WHERE event_key = ?'
    );
    $processed->execute([$eventKey]);

    http_response_code(200);
    echo 'OK';
} catch (Throwable $exception) {
    error_log('RemoWork Paystack webhook error: ' . $exception->getMessage());
    // Non-2xx response lets Paystack retry transient processing failures.
    http_response_code(500);
    echo 'Processing failed';
}
