<?php
// api/web_login.php
session_start();
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

include_once 'db_connect.php';

$data = json_decode(file_get_contents("php://input"));

if (!isset($data->username) || !isset($data->password)) {
    http_response_code(400);
    echo json_encode(["error" => "Username and password required"]);
    exit;
}

try {
    // UPDATED: Fetch the role and branch_id
    $stmt = $pdo->prepare("SELECT admin_id, client_id, username, password_hash, role, branch_id FROM web_admins WHERE username = ?");
    $stmt->execute([$data->username]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($data->password, $admin['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $admin['admin_id'];
        $_SESSION['client_id'] = $admin['client_id']; 
        $_SESSION['username'] = $admin['username'];
        
        // NEW: Store Enterprise Roles
        $_SESSION['role'] = $admin['role'];
        
        // If they are a global admin without a branch assigned, default their view to the HQ branch
        if (empty($admin['branch_id'])) {
            $stmt_hq = $pdo->prepare("SELECT branch_id FROM inv_branches WHERE client_id = ? AND is_hq = TRUE LIMIT 1");
            $stmt_hq->execute([$admin['client_id']]);
            $hq = $stmt_hq->fetch();
            $_SESSION['current_branch_id'] = $hq ? $hq['branch_id'] : null;
        } else {
            $_SESSION['current_branch_id'] = $admin['branch_id'];
        }
    
        echo json_encode(["success" => true, "message" => "Login successful"]);
    } else {
        http_response_code(401);
        echo json_encode(["error" => "Invalid credentials"]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Database error"]);
}
?>