<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/paypay_errors.log');

register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== null) {
        error_log("Fatal error: " . print_r($error, true));
    }
});

use PayPay\OpenPaymentAPI\Client;
use PayPay\OpenPaymentAPI\Models\CreateQrCodePayload;
use PayPay\OpenPaymentAPI\Models\OrderItem;

require_once 'secrets.php';

try {
    $client = new Client([
       'API_KEY'    => API_KEY,
       'API_SECRET' => API_SECRET,
       'MERCHANT_ID'=> MERCHANT_ID 
    ], false);

    $CQCPayload = new CreateQrCodePayload();
    $merchantPaymentId = "payment-" . bin2hex(random_bytes(8));
    $CQCPayload->setMerchantPaymentId($merchantPaymentId);
    $CQCPayload->setRequestedAt();
    $CQCPayload->setCodeType("ORDER_QR");

    $OrderItems = [];
    $OrderItems[] = (new OrderItem())
        ->setName('Cake')
        ->setQuantity(1)
        ->setUnitPrice(['amount' => 20, 'currency' => 'JPY']);

    $CQCPayload->setOrderItems($OrderItems);

    $amount = [
        "amount" => 1,
        "currency" => "JPY"
    ];
    $CQCPayload->setAmount($amount);

    $CQCPayload->setRedirectType('WEB_LINK');
    $CQCPayload->setRedirectUrl("https://www.google.com");

    $response = $client->code->createQRCode($CQCPayload);

    if (!isset($response['resultInfo']['code']) || $response['resultInfo']['code'] !== 'SUCCESS') {
        error_log("PayPay API error: " . json_encode($response));
        throw new Exception("PayPay API returned error: " . ($response['resultInfo']['message'] ?? 'Unknown error'));
    }

    $data = $response['data'];

} catch (Exception $e) {
    error_log("Exception caught while creating QR code: " . $e->getMessage());
    $data = null;
}
