<?php
// api/check_updates.php
session_start();
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['client_id'])) {
    http_response_code(401); exit;
}

$admin_id = $_SESSION['admin_id'];
$client_id = $_SESSION['client_id'];

// Close the session writing immediately so we don't block other requests
session_write_close(); 

try {
    // THE FIX: Hard Security Check on the Heartbeat
    $stmt_check = $pdo->prepare("SELECT admin_id FROM web_admins WHERE admin_id = ?");
    $stmt_check->execute([$admin_id]);
    if (!$stmt_check->fetch()) {
        http_response_code(401); exit; // Triggers the auto-redirect in app.js
    }

    // Check what the latest transaction ID is for this specific tenant
    $stmt = $pdo->prepare("SELECT MAX(transaction_id) as latest_tx FROM inv_transactions WHERE client_id = ?");
    $stmt->execute([$client_id]);
    $result = $stmt->fetch();

    echo json_encode([
        "success" => true, 
        "latest_tx" => $result['latest_tx'] ?? 0
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Database error"]);
}
?>