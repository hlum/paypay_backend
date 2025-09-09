<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');



ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/paypay_errors.log');


//Preflight requests????
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(response_code: 200);
    exit;
}


// Post?????????
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['error' => 'Method Not Allowed. Use POST.']);
    exit;
}


register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== null) {
        error_log("Fatal error: " . print_r($error, true));
    }
});

use PayPay\OpenPaymentAPI\Client;
use PayPay\OpenPaymentAPI\Models\CreateQrCodePayload;
use PayPay\OpenPaymentAPI\Models\OrderItem;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/secrets.php';

// APIKEY ???
$headers = getallheaders();
$client_api_key = $headers['Authorization'] ?? $headers['authorization'] ?? '';
// Remove "Bearer " prefix if present
if ($client_api_key && strpos($client_api_key, 'Bearer ') === 0) {
    $client_api_key = substr($client_api_key, 7);
}

checkAPIKey($client_api_key);


// 1: create_payment_url
// 2: check_payment_status
$method = $_POST['method'] ?? 'create_payment_url';
if ($method === 'check_payment_status') {
    $merchantPaymentID = $_POST['merchantID'] ?? null;

    if ($merchantPaymentID === null || !is_string($merchantPaymentID) || trim($merchantPaymentID) === '') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid merchantPaymentID: ' . $merchantPaymentID]);
        exit;
    }

    $client = CreateClient();
    $response =  $client->code->getPaymentDetails($merchantPaymentID);
    $data = $response['data'];
    echo json_encode([
        'status' => 'success',
        'data' => $data
    ]);
    exit;
}



// POST??????
$product_name = $_POST['product_name'] ?? null;
if ($product_name === null || !is_string($product_name) || trim($product_name) === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid product name']);
    exit;
}

$quantity = (int)($_POST['quantity'] ?? 1);
if (!is_numeric($quantity) || $quantity <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid quantity value']);
    exit;
}

$unit_price = $_POST['price'] ?? null;
if ($unit_price === null || !is_numeric($unit_price) || $unit_price <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid unit_price value']);
    exit;
}

$redirect_url = $_POST['redirect_url'] ?? 'https://www.google.com';

try {
    createPaymentQRCode($product_name, $quantity, $unit_price, $redirect_url);
} catch (Exception $e) {
    error_log("Exception caught while creating QR code: " . $e->getMessage());
    echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage() ?: 'Unknown error occured.'
        ]);
    $data = null;
}










function createCQCPayload($product_name, $quantity, $unit_price, $redirect_url, $merchantPaymentId) {
    $payload = new CreateQrCodePayload();
    $payload->setMerchantPaymentId($merchantPaymentId);
    $payload->setRequestedAt();
    $payload->setCodeType("ORDER_QR");

    $OrderItems = [];
    $total_amount = $unit_price * $quantity;
    $OrderItems[] = (new OrderItem())
        ->setName($product_name)
        ->setQuantity($quantity)
        ->setUnitPrice(['amount' => (int)$unit_price, 'currency' => 'JPY']);

    $payload->setOrderItems($OrderItems);

    $amount = [
        "amount" => (int)$total_amount,
        "currency" => "JPY"
    ];
    $payload->setAmount($amount);

    $payload->setRedirectType('APP_DEEP_LINK');
    $payload->setRedirectUrl($redirect_url);

    return $payload;
}



function createClient() {
    return new Client([
       'API_KEY'    => API_KEY,
       'API_SECRET' => API_SECRET,
       'MERCHANT_ID'=> MERCHANT_ID 
    ], false);
}



function createPaymentQRCode($product_name, $quantity, $unit_price, $redirect_url) {
    $client = createClient();

    $merchantPaymentId = "payment-" . bin2hex(random_bytes(8));

    $CQCPayload = createCQCPayload($product_name, $quantity, $unit_price, $redirect_url, $merchantPaymentId);

    $response = $client->code->createQRCode($CQCPayload);

    if (!isset($response['resultInfo']['code']) || $response['resultInfo']['code'] !== 'SUCCESS') {
        error_log("PayPay API error: " . json_encode($response));
        throw new Exception("PayPay API returned error: " . ($response['resultInfo']['message'] ?? 'Unknown error'));
    }

    $data = $response['data'];

	if ($data) {
    echo json_encode([
        'status' => 'success',
        'data' => [
            'url' => $data['url'] ?? null,
            'deeplink' => $data['deeplink'] ?? null,
            'merchantPaymentId' => $merchantPaymentId
        ]
    ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to create QR code'
        ]);
    }
}


function checkAPIKey($client_api_key) {
    // POST_API_KEY????????????500??????
    if(!defined('POST_API_KEY')) {
        http_response_code(500); // Internal Server Error
        echo json_encode(['status' => 'error', 'message' => 'API configuration error.']);
        exit;
    }

    // API???????????400??????
    if (empty($client_api_key)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'API Key is required']);
        exit;
    }

    if(!hash_equals(POST_API_KEY, $client_api_key)) {
        http_response_code(403); // Forbidden
        echo json_encode(['status' => 'error', 'message' => 'Invalid API Key']);
        exit;
    }

}