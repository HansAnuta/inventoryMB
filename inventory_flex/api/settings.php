<?php
// api/settings.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['client_id'])) {
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized access."]);
    exit;
}
$client_id = $_SESSION['client_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Fetch store info
    $stmt = $pdo->prepare("SELECT client_name, created_at FROM api_clients WHERE client_id = ?");
    $stmt->execute([$client_id]);
    echo json_encode($stmt->fetch());
    
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents("php://input"));
    
    // In api/settings.php, inside the 'regenerate_key' action block:
    if (isset($data->action) && $data->action === 'regenerate_key') {
        $raw_secret = bin2hex(random_bytes(32));
        
        // NEW: Prefix the key with the client_id and a dot
        $full_api_key = $client_id . '.' . $raw_secret;
        
        $hashed_key = password_hash($full_api_key, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("UPDATE api_clients SET api_key_hash = ? WHERE client_id = ?");
        $stmt->execute([$hashed_key, $client_id]);
        
        echo json_encode(["success" => true, "new_api_key" => $full_api_key]);
    }
}
?>