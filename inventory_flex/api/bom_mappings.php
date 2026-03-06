<?php
// api/bom_mappings.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['client_id'])) {
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized access or expired session."]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$client_id = $_SESSION['client_id'];

try {
    switch ($method) {
        case 'GET':
            $sql = "SELECT b.*, i.name as raw_material_name, i.unit_of_measure 
                    FROM bom_mappings b 
                    JOIN inv_items i ON b.item_id = i.item_id 
                    WHERE b.client_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$client_id]);
            echo json_encode($stmt->fetchAll());
            break;

        case 'POST':
            $data = json_decode(file_get_contents("php://input"));
            
            if (!isset($data->external_product_id) || trim($data->external_product_id) === '' || !isset($data->item_id) || !isset($data->quantity_needed) || trim($data->quantity_needed) === '') {
                throw new Exception("External Product ID, Item ID, and Quantity are required.");
            }

            $external_variant_id = !empty($data->external_variant_id) ? trim($data->external_variant_id) : null;
            $yield_percent = isset($data->yield_percent) && $data->yield_percent > 0 ? (float)$data->yield_percent : 100.00; // Default to 100%

            $sql = "INSERT INTO bom_mappings (client_id, external_product_id, external_variant_id, item_id, quantity_needed, yield_percent) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $client_id, 
                trim($data->external_product_id), 
                $external_variant_id, 
                (int)$data->item_id, 
                (float)$data->quantity_needed,
                $yield_percent
            ]);
            
            echo json_encode(["success" => true, "mapping_id" => $pdo->lastInsertId()]);
            break;

        case 'DELETE':
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->mapping_id)) throw new Exception("Mapping ID is required.");
            
            $stmt = $pdo->prepare("DELETE FROM bom_mappings WHERE mapping_id = ? AND client_id = ?");
            $stmt->execute([$data->mapping_id, $client_id]);
            
            echo json_encode(["success" => true, "message" => "Mapping deleted."]);
            break;

        default:
            http_response_code(405); echo json_encode(["error" => "Method not allowed"]); break;
    }
} catch (Exception $e) {
    http_response_code(400); echo json_encode(["error" => $e->getMessage()]);
}
?>