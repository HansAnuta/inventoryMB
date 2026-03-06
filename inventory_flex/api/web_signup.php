<?php
// api/web_signup.php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

$data = json_decode(file_get_contents("php://input"));

if (empty($data->username) || empty($data->password) || empty($data->tenant_name)) {
    http_response_code(400);
    echo json_encode(["error" => "Username, Password, and Store/Tenant Name are required."]);
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Check if username exists
    $stmt_check = $pdo->prepare("SELECT admin_id FROM web_admins WHERE username = ?");
    $stmt_check->execute([trim($data->username)]);
    if ($stmt_check->fetch()) {
        throw new Exception("This username is already taken.");
    }
    
    // 1. Create the Tenant in api_clients (Temporary empty hash)
    $stmt_tenant = $pdo->prepare("INSERT INTO api_clients (client_name, api_key_hash) VALUES (?, ?)");
    $stmt_tenant->execute([trim($data->tenant_name), 'pending']);
    $new_client_id = $pdo->lastInsertId();

    // 2. Generate the formatted API Key using the new ID
    $raw_secret = bin2hex(random_bytes(32)); 
    $full_api_key = $new_client_id . '.' . $raw_secret;
    $hashed_key = password_hash($full_api_key, PASSWORD_DEFAULT);

    // 3. Update the Tenant with the real hash
    $stmt_update = $pdo->prepare("UPDATE api_clients SET api_key_hash = ? WHERE client_id = ?");
    $stmt_update->execute([$hashed_key, $new_client_id]);

    // 4. Create the Web Admin
    $hashed_password = password_hash($data->password, PASSWORD_DEFAULT);
    $stmt_admin = $pdo->prepare("INSERT INTO web_admins (client_id, username, password_hash) VALUES (?, ?, ?)");
    $stmt_admin->execute([$new_client_id, trim($data->username), $hashed_password]);

    $pdo->commit();

    // SUCCESS: Notice we are NO LONGER returning the api_key here for security reasons.
    echo json_encode([
        "success" => true, 
        "message" => "Tenant created successfully! You can now log in."
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(400);
    echo json_encode(["error" => $e->getMessage()]);
}
?>