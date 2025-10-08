<?php


error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json; charset=utf-8');


$MERCHANT_KEY = '$2y$10$VqOdRRE21p6/mGJLjyglk.J7zFM7tusWPQRcVtG7fbCjV9lsSTREO';

$ENDPOINTS = [
    "create"   => "https://sandboxtest.space/en/purchase/create-transaction",
    "deposit"  => "https://sandboxtest.space/en/purchase/get-deposit-details",
    "validate" => "https://sandboxtest.space/api/v1/validate-transaction"
];

function post_json($url, $payload) {
    $ch = curl_init($url);
    $json = json_encode($payload);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_SSL_VERIFYPEER => false, 
        CURLOPT_TIMEOUT => 20
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return ["status" => false, "error" => "cURL error: $err"];
    }
    $decoded = json_decode($resp, true);
    if ($decoded === null) {
        return ["status" => false, "error" => "Invalid JSON from API", "raw" => $resp];
    }
    return $decoded;
}

function log_debug($title, $data = null) {
    $log = "==== " . date("Y-m-d H:i:s") . " ====\n$title\n";
    if ($data) $log .= print_r($data, true) . "\n";
    file_put_contents("debug.log", $log . "\n", FILE_APPEND);
}

$action = $_GET['action'] ?? '';
$body   = file_get_contents("php://input");
$data   = json_decode($body, true) ?? [];

try {
    switch ($action) {

        case "create_transaction":
            $amount = $data["amount"] ?? 10;
            $payload = [
                "merchant_key" => $MERCHANT_KEY,
                "invoice" => [
                    "items" => [[
                        "name" => "Deposit",
                        "price" => $amount,
                        "description" => "deposit",
                        "qty" => 1
                    ]],
                    "invoice_id" => "INV" . time(),
                    "invoice_description" => "Deposit",
                    "total" => $amount
                ],
                "currency_code" => "INR",
                "ip" => $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1",
                "domain" => $_SERVER["HTTP_HOST"] ?? "localhost",
                "user_id" => "demoUser"
            ];

            $res = post_json($ENDPOINTS["create"], $payload);
            log_debug("CREATE_TRANSACTION", $res);

            if (!isset($res["status"]) || !$res["status"]) {
                $res = [
                    "status" => true,
                    "success_message" => "Sandbox offline - dummy token created",
                    "data" => ["token" => "dummy_token_" . rand(10000, 99999)]
                ];
            }

            echo json_encode($res);
            break;

        case "get_deposit":
            $token = $data["token"] ?? "";
            $amount = $data["amount"] ?? 10;
            if (!$token) {
                echo json_encode(["status" => false, "error" => "Missing token"]);
                exit;
            }

            $payload = [
                "merchant_key" => $MERCHANT_KEY,
                "token" => $token,
                "type" => "upi"
            ];

            $res = post_json($ENDPOINTS["deposit"], $payload);
            log_debug("GET_DEPOSIT", $res);

            if (!isset($res["status"]) || !$res["status"] || empty($res["data"]["qr"])) {
                $upiLink = "upi://pay?pa=demo@upi&pn=Demo%20Merchant&am={$amount}&cu=INR";
                $qrUrl   = "https://api.qrserver.com/v1/create-qr-code/?size=240x240&data=" . urlencode($upiLink);

                $res = [
                    "status" => true,
                    "success_message" => "Dummy deposit data",
                    "data" => [
                        "qr" => $qrUrl,
                        "link" => $upiLink,
                        "amount" => $amount
                    ]
                ];
            }

            echo json_encode($res);
            break;

        case "validate_transaction":
            $token = $data["token"] ?? "";
            if (!$token) {
                echo json_encode(["status" => false, "error" => "Missing token"]);
                exit;
            }

            $payload = [
                "token" => $token,
                "merchant_key" => $MERCHANT_KEY
            ];

            $res = post_json($ENDPOINTS["validate"], $payload);
            log_debug("VALIDATE_TRANSACTION", $res);

         
            if (!isset($res["status"]) || !$res["status"]) {
                $res = [
                    "status" => true,
                    "transaction_status" => "Pending",
                    "success_message" => "Dummy validation (sandbox offline)"
                ];
            }

            echo json_encode($res);
            break;

        default:
            echo json_encode(["status" => false, "error" => "Invalid action"]);
            break;
    }

} catch (Exception $e) {
    log_debug("EXCEPTION", $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => false, "error" => "Server error: " . $e->getMessage()]);
}

