<?php
// api/suppliers.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['client_id'])) {
    http_response_code(401); echo json_encode(["error" => "Unauthorized access."]); exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$client_id = $_SESSION['client_id'];

try {
    switch ($method) {
        case 'GET':
            $stmt = $pdo->prepare("SELECT * FROM inv_suppliers WHERE client_id = ? ORDER BY name ASC");
            $stmt->execute([$client_id]);
            echo json_encode($stmt->fetchAll());
            break;

        case 'POST':
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->name)) throw new Exception("Supplier name is required.");
            
            $stmt = $pdo->prepare("INSERT INTO inv_suppliers (client_id, name, contact_person, phone, email, address) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $client_id, trim($data->name), trim($data->contact_person ?? ''), 
                trim($data->phone ?? ''), trim($data->email ?? ''), trim($data->address ?? '')
            ]);
            echo json_encode(["success" => true, "id" => $pdo->lastInsertId(), "message" => "Supplier added successfully."]);
            break;

        case 'DELETE':
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->supplier_id)) throw new Exception("Supplier ID is required.");
            
            $stmt = $pdo->prepare("DELETE FROM inv_suppliers WHERE supplier_id = ? AND client_id = ?");
            $stmt->execute([$data->supplier_id, $client_id]);
            echo json_encode(["success" => true, "message" => "Supplier deleted."]);
            break;

        default:
            http_response_code(405); echo json_encode(["error" => "Method not allowed"]); break;
    }
} catch (Exception $e) {
    http_response_code(400); echo json_encode(["error" => $e->getMessage()]);
}
?>