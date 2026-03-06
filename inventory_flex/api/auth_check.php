<?php
// api/auth_check.php
session_start();
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

// 1. Check if the session file exists
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['client_id'])) {
    http_response_code(401);
    exit;
}

try {
    // 2. HARD CHECK: Verify the user still exists in the database!
    $stmt = $pdo->prepare("SELECT admin_id FROM web_admins WHERE admin_id = ? AND client_id = ?");
    $stmt->execute([$_SESSION['admin_id'], $_SESSION['client_id']]);
    
    if (!$stmt->fetch()) {
        // The DB was wiped or user was deleted! Kill the ghost session.
        session_unset();
        session_destroy();
        http_response_code(401);
        exit;
    }

    // In api/auth_check.php, find the success response and update it:

// Ensure a token exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

echo json_encode([
    "success" => true, 
    "csrf_token" => $_SESSION['csrf_token'] // Pass token to frontend
]);

} catch (Exception $e) {
    http_response_code(500);
    exit;
}
?>