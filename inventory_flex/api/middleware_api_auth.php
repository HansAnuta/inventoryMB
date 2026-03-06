<?php
// api/middleware_api_auth.php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With, x-api-key");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200); exit;
}

include_once 'db_connect.php';

$headers = apache_request_headers();
$api_key = $headers['x-api-key'] ?? $headers['X-Api-Key'] ?? null;

if (!$api_key) {
    http_response_code(401); echo json_encode(["error" => "Unauthorized: Missing API Key"]); exit;
}

try {
    // 1. Split the API Key to get the client_id
    $parts = explode('.', $api_key);
    if (count($parts) !== 2 || !is_numeric($parts[0])) {
        http_response_code(401); echo json_encode(["error" => "Unauthorized: Invalid API Key format"]); exit;
    }
    
    $client_id_from_key = (int)$parts[0];

    // 2. Direct O(1) Lookup - Fast and efficient
    $stmt = $pdo->prepare("SELECT client_id, client_name, api_key_hash FROM api_clients WHERE client_id = ? AND status = 'active'");
    $stmt->execute([$client_id_from_key]);
    $client = $stmt->fetch();

    // 3. Verify the hash
    if (!$client || !password_verify($api_key, $client['api_key_hash'])) {
        http_response_code(401); echo json_encode(["error" => "Unauthorized: Invalid or suspended API Key"]); exit;
    }

    $GLOBALS['api_client_id'] = $client['client_id'];
    $GLOBALS['api_client_name'] = $client['client_name'];

} catch (Exception $e) {
    http_response_code(500); echo json_encode(["error" => "Internal Server Error"]); exit;
}
?>