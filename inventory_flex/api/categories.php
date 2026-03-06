<?php
// api/categories.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

// Security Gate: Check if web admin is logged in
if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized access"]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$client_id = $_SESSION['client_id']; // True Multi-Tenancy

try {
    switch ($method) {
        case 'GET':
            // Fetch all categories
            $stmt = $pdo->prepare("SELECT * FROM inv_categories WHERE client_id = ? ORDER BY name ASC");
            $stmt->execute([$client_id]);
            echo json_encode($stmt->fetchAll());
            break;

        case 'POST':
            // Add new category
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->name)) throw new Exception("Category name is required.");
            
            $stmt = $pdo->prepare("INSERT INTO inv_categories (client_id, name) VALUES (?, ?)");
            $stmt->execute([$client_id, trim($data->name)]);
            echo json_encode(["success" => true, "id" => $pdo->lastInsertId()]);
            break;

        case 'PUT':
            // Update category
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->category_id) || empty($data->name)) throw new Exception("ID and Name required.");
            
            $stmt = $pdo->prepare("UPDATE inv_categories SET name = ? WHERE category_id = ? AND client_id = ?");
            $stmt->execute([trim($data->name), $data->category_id, $client_id]);
            echo json_encode(["success" => true]);
            break;

        case 'DELETE':
            // Delete category
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->category_id)) throw new Exception("Category ID required.");
            
            // Note: inv_items mapped to this category will have category_id set to NULL due to ON DELETE SET NULL in SQL
            $stmt = $pdo->prepare("DELETE FROM inv_categories WHERE category_id = ? AND client_id = ?");
            $stmt->execute([$data->category_id, $client_id]);
            echo json_encode(["success" => true]);
            break;

        default:
            http_response_code(405);
            echo json_encode(["error" => "Method not allowed"]);
            break;
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(["error" => $e->getMessage()]);
}
?>