<?php
declare(strict_types=1);

/**
 * Server-side Paystack API client.
 * Never expose PAYSTACK_SECRET_KEY to browser code or commit it.
 */

function paystack_secret_key(): string
{
    $key = getenv('PAYSTACK_SECRET_KEY') ?: '';
    if ($key === '' || !str_starts_with($key, 'sk_test_')) {
        throw new RuntimeException('A Paystack test secret key is not configured.');
    }
    return $key;
}

function paystack_api_request(string $endpoint, string $method = 'GET', ?array $payload = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is not enabled.');
    }

    $url = 'https://api.paystack.co/' . ltrim($endpoint, '/');
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Could not initialize Paystack connection.');
    }

    $headers = [
        'Authorization: Bearer ' . paystack_secret_key(),
        'Content-Type: application/json',
        'Accept: application/json',
    ];

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
    ];

    if ($payload !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
    }

    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        throw new RuntimeException('Paystack connection failed: ' . $curlError);
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Paystack returned an invalid response.');
    }
    if ($httpCode < 200 || $httpCode >= 300 || ($decoded['status'] ?? false) !== true) {
        throw new RuntimeException((string) ($decoded['message'] ?? 'Paystack request failed.'));
    }

    return $decoded;
}

function paystack_initialize_transaction(array $payload): array
{
    return paystack_api_request('transaction/initialize', 'POST', $payload);
}

function paystack_verify_transaction(string $reference): array
{
    if ($reference === '' || strlen($reference) > 100) {
        throw new InvalidArgumentException('Invalid payment reference.');
    }
    return paystack_api_request('transaction/verify/' . rawurlencode($reference));
}
