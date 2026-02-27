<?php
ini_set('display_errors', 0);
error_reporting(0);
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed"]);
    exit;
}

$inputJSON = file_get_contents('php://input');
$input = json_decode($inputJSON, TRUE);

if (!isset($input['amount'])) {
    http_response_code(400);
    echo json_encode(["error" => "Missing amount"]);
    exit;
}

$amount = floatval($input['amount']);
$payer_name = isset($input['payer_name']) ? $input['payer_name'] : "vestido lindda";

// HorsePay Credentials provided by User
$client_key = "2fc00bb652246888c4c89bf1e88bdfbd66b4265369b971fc97226dbcedfcee37";
$client_secret = "fcb7a86342fa419b3b7b9d6e4bf97579f871fb4848f45903784481805cd44ed1";

// Step 1: Get Access Token
$auth_url = "https://api.horsepay.io/auth/token";
$auth_data = json_encode([
    "client_key" => $client_key,
    "client_secret" => $client_secret
]);

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $auth_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $auth_data);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Content-Length: ' . strlen($auth_data)
]);

$auth_response_raw = curl_exec($ch);
$auth_httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($auth_httpcode !== 200) {
    error_log("HorsePay Auth Error (HTTP $auth_httpcode): " . $auth_response_raw);
    http_response_code(500);
    echo json_encode(["error" => "Falha na autenticação do gateway."]);
    exit;
}

$auth_response = json_decode($auth_response_raw, true);
if (!isset($auth_response['access_token'])) {
    error_log("HorsePay Auth Error: No access_token found. Response: " . $auth_response_raw);
    http_response_code(500);
    echo json_encode(["error" => "Falha na autenticação do gateway (Token ausente)."]);
    exit;
}

$access_token = $auth_response['access_token'];

// Step 2: Create PIX Order
$pix_url = "https://api.horsepay.io/transaction/neworder?utm_source=FB&utm_campaign={{campaign.name}}|{{campaign.id}}&utm_medium={{adset.name}}|{{adset.id}}&utm_content={{ad.name}}|{{ad.id}}&utm_term={{placement}}";
// Note: Generating the URL of the current request if possible, or using the domain
$callback_url = "https://" . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : "site.com");

$pix_data = json_encode([
    "amount" => $amount,
    "payer_name" => $payer_name,
    "callback_url" => $callback_url
]);

$ch2 = curl_init();
curl_setopt($ch2, CURLOPT_URL, $pix_url);
curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch2, CURLOPT_POST, true);
curl_setopt($ch2, CURLOPT_POSTFIELDS, $pix_data);
curl_setopt($ch2, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $access_token,
    'Content-Length: ' . strlen($pix_data)
]);

$pix_response_raw = curl_exec($ch2);
$pix_httpcode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
curl_close($ch2);

$pix_response = json_decode($pix_response_raw, true);

if ($pix_httpcode !== 200 || (isset($pix_response['status']) && $pix_response['status'] !== 0)) {
    error_log("HorsePay PIX Gen Error (HTTP $pix_httpcode): " . $pix_response_raw);
    http_response_code($pix_httpcode === 200 ? 500 : $pix_httpcode);
    echo json_encode(["error" => "Falha ao gerar o PIX. Tente novamente."]);
    exit;
}

// Return the expected frontend structure
$response = [
    "success" => true,
    "pix" => [
        "qrcode" => $pix_response['copy_past'],
        "base64_image" => $pix_response['payment']
    ],
    "horsepay_raw" => $pix_response
];

echo json_encode($response);
?>