<?php
declare(strict_types=1);

use PayPay\OpenPaymentAPI\Client;
use PayPay\OpenPaymentAPI\Models\CreateQrCodePayload;
use PayPay\OpenPaymentAPI\Models\OrderItem;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/secrets.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/paypay_errors.log');

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error !== null) {
        error_log("Fatal error: " . print_r($error, true));
    }
});

// -------------------- Request Handling -------------------- //

function handleRequest(): void {
    // Handle preflight (CORS)
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        sendResponse(200, ['status' => 'ok']);
        return;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendResponse(405, ['error' => 'Method Not Allowed. Use POST.']);
        return;
    }

    $apiKey = extractApiKey();
    checkAPIKey($apiKey);

    $method = $_POST['method'] ?? 'create_payment_url';
    switch ($method) {
        case 'check_payment_status':
            handleCheckPaymentStatus();
            break;
        case 'create_payment_url':
        default:
            handleCreatePayment();
            break;
    }
}

// -------------------- Handlers -------------------- //

function handleCheckPaymentStatus(): void {
    $merchantPaymentID = $_POST['merchantID'] ?? null;

    if (!isValidString($merchantPaymentID)) {
        sendResponse(400, ['status' => 'error', 'message' => 'Invalid merchantPaymentID']);
        return;
    }

    $client = createClient();
    $response = $client->code->getPaymentDetails($merchantPaymentID);

    sendResponse(200, ['status' => 'success', 'data' => $response['data'] ?? null]);
}

function handleCreatePayment(): void {
    $productName   = $_POST['product_name'] ?? null;
    $quantity      = (int)($_POST['quantity'] ?? 1);
    $unitPrice     = $_POST['price'] ?? null;
    $redirectUrl   = $_POST['redirect_url'] ?? 'https://www.google.com';

    // Validate input
    if (!isValidString($productName)) {
        sendResponse(400, ['status' => 'error', 'message' => 'Invalid product name']);
        return;
    }
    if ($quantity <= 0) {
        sendResponse(400, ['status' => 'error', 'message' => 'Invalid quantity value']);
        return;
    }
    if ($unitPrice === null || !is_numeric($unitPrice) || $unitPrice <= 0) {
        sendResponse(400, ['status' => 'error', 'message' => 'Invalid unit_price value']);
        return;
    }

    try {
        $client = createClient();
        $merchantPaymentId = "payment-" . bin2hex(random_bytes(8));
        $payload = createCQCPayload($productName, $quantity, (int)$unitPrice, $redirectUrl, $merchantPaymentId);

        $response = $client->code->createQRCode($payload);

        if (($response['resultInfo']['code'] ?? '') !== 'SUCCESS') {
            error_log("PayPay API error: " . json_encode($response));
            throw new Exception("PayPay API error: " . ($response['resultInfo']['message'] ?? 'Unknown'));
        }

        sendResponse(200, [
            'status' => 'success',
            'data'   => [
                'url'              => $response['data']['url'] ?? null,
                'deeplink'         => $response['data']['deeplink'] ?? null,
                'merchantPaymentId'=> $merchantPaymentId
            ]
        ]);
    } catch (Exception $e) {
        error_log("Exception: " . $e->getMessage());
        sendResponse(500, ['status' => 'error', 'message' => $e->getMessage()]);
    }
}

// -------------------- Utilities -------------------- //

function extractApiKey(): string {
    $headers = getallheaders();
    $key = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    return (strpos($key, 'Bearer ') === 0) ? substr($key, 7) : $key;
}

function createClient(): Client {
    return new Client([
        'API_KEY'    => API_KEY,
        'API_SECRET' => API_SECRET,
        'MERCHANT_ID'=> MERCHANT_ID
    ], false);
}

function createCQCPayload(string $productName, int $quantity, int $unitPrice, string $redirectUrl, string $merchantPaymentId): CreateQrCodePayload {
    $payload = new CreateQrCodePayload();
    $payload->setMerchantPaymentId($merchantPaymentId);
    $payload->setRequestedAt();
    $payload->setCodeType("ORDER_QR");

    $payload->setOrderItems([
        (new OrderItem())
            ->setName($productName)
            ->setQuantity($quantity)
            ->setUnitPrice(['amount' => $unitPrice, 'currency' => 'JPY'])
    ]);

    $payload->setAmount([
        "amount"   => $unitPrice * $quantity,
        "currency" => "JPY"
    ]);

    $payload->setRedirectType('APP_DEEP_LINK');
    $payload->setRedirectUrl($redirectUrl);

    return $payload;
}

function checkAPIKey(string $apiKey): void {
    if (!defined('POST_API_KEY')) {
        sendResponse(500, ['status' => 'error', 'message' => 'API configuration error.']);
    }
    if (empty($apiKey)) {
        sendResponse(400, ['status' => 'error', 'message' => 'API Key is required']);
    }
    if (!hash_equals(POST_API_KEY, $apiKey)) {
        sendResponse(403, ['status' => 'error', 'message' => 'Invalid API Key']);
    }
}

function isValidString($value): bool {
    return is_string($value) && trim($value) !== '';
}

function sendResponse(int $statusCode, array $data): void {
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

// -------------------- Run -------------------- //
handleRequest();
