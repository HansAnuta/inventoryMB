<?php
// api/items.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

// Enterprise Security Gate: Check if admin is logged in AND assigned to a branch
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['current_branch_id'])) {
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized access or no branch assigned."]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$client_id = $_SESSION['client_id']; 
$branch_id = $_SESSION['current_branch_id']; // Target the specific branch stock

try {
    switch ($method) {
        case 'GET':
            $status_filter = $_GET['status'] ?? 'active';
            
            // JOIN the new branch stock table to get local quantities and par levels
            $sql = "SELECT i.*, c.name as category_name, 
                           COALESCE(bs.stock_level, 0) as stock_level, 
                           COALESCE(bs.reorder_level, 0) as reorder_level
                    FROM inv_items i 
                    LEFT JOIN inv_categories c ON i.category_id = c.category_id 
                    LEFT JOIN inv_branch_stock bs ON i.item_id = bs.item_id AND bs.branch_id = ?
                    WHERE i.client_id = ? AND i.status = ?
                    ORDER BY i.name ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$branch_id, $client_id, $status_filter]);
            echo json_encode($stmt->fetchAll());
            break;

        case 'PUT':
            $data = json_decode(file_get_contents("php://input"));
            
            if (isset($data->action) && $data->action === 'restore') {
                $stmt = $pdo->prepare("UPDATE inv_items SET status = 'active' WHERE item_id = ? AND client_id = ?");
                $stmt->execute([$data->item_id, $client_id]);
                echo json_encode(["success" => true, "message" => "Item restored successfully."]);
                break;
            }

            if (empty($data->item_id) || empty($data->name) || empty($data->unit_of_measure)) {
                throw new Exception("Item ID, Name, and Unit of Measure are required.");
            }

            $pdo->beginTransaction();

            $category_id = !empty($data->category_id) ? (int)$data->category_id : null;
            $requires_expiry = !empty($data->requires_expiry) ? 1 : 0;

            // 1. Update Master HQ Catalog
            $sql_update = "UPDATE inv_items SET category_id = ?, sku = ?, name = ?, type = ?, unit_of_measure = ?, requires_expiry = ? WHERE item_id = ? AND client_id = ?";
            $stmt = $pdo->prepare($sql_update);
            $stmt->execute([
                $category_id, htmlspecialchars(trim($data->sku ?? '')), trim($data->name), 
                htmlspecialchars(trim($data->type ?? 'raw_material')), trim($data->unit_of_measure), 
                $requires_expiry, $data->item_id, $client_id
            ]);

            // 2. Update Branch-Specific Par Level
            $reorder_level = (float)($data->reorder_level ?? 0);
            $sql_stock = "INSERT INTO inv_branch_stock (branch_id, item_id, stock_level, reorder_level) 
                          VALUES (?, ?, 0, ?) 
                          ON DUPLICATE KEY UPDATE reorder_level = ?";
            $stmt_stock = $pdo->prepare($sql_stock);
            $stmt_stock->execute([$branch_id, $data->item_id, $reorder_level, $reorder_level]);

            // 3. System Audit Log
            $stmt_audit = $pdo->prepare("INSERT INTO system_audit_logs (client_id, admin_id, action_type, target_table, target_id) VALUES (?, ?, 'UPDATE', 'inv_items', ?)");
            $stmt_audit->execute([$client_id, $_SESSION['admin_id'], $data->item_id]);

            $pdo->commit();
            echo json_encode(["success" => true, "message" => "Item updated."]);
            break;

        case 'DELETE':
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->item_id)) throw new Exception("Item ID is required.");
            
            $stmt = $pdo->prepare("UPDATE inv_items SET status = 'archived' WHERE item_id = ? AND client_id = ?");
            $stmt->execute([$data->item_id, $client_id]);
            
            echo json_encode(["success" => true, "message" => "Item moved to trash."]);
            break;

        case 'POST':
            $data = json_decode(file_get_contents("php://input"));
            
            if (empty($data->name) || empty($data->unit_of_measure)) {
                throw new Exception("Item name and unit of measure are strictly required.");
            }

            $pdo->beginTransaction();

            $category_id = !empty($data->category_id) ? (int)$data->category_id : null;
            $sku = htmlspecialchars(trim($data->sku ?? ''));
            $type = htmlspecialchars(trim($data->type ?? 'raw_material'));
            $requires_expiry = !empty($data->requires_expiry) ? 1 : 0;

            $bulk_qty = (float)($data->bulk_qty ?? 0);
            $units_per_bulk = (float)($data->units_per_bulk ?? 0);
            $content_per_unit = (float)($data->content_per_unit ?? 1);
            $cost_input = (float)($data->cost_input ?? 0);
            $cost_method = $data->cost_method ?? 'bulk';

            $stock_level = $bulk_qty * $units_per_bulk * $content_per_unit;

            $mac = 0;
            if ($cost_method === 'bulk') {
                $mac = $stock_level > 0 ? ($cost_input / $stock_level) : 0;
            } else {
                $mac = $content_per_unit > 0 ? ($cost_input / $content_per_unit) : 0;
            }

            // 1. Insert into Master HQ Catalog (Notice stock_level and reorder_level are gone!)
            $sql_insert = "INSERT INTO inv_items (client_id, category_id, sku, name, type, unit_of_measure, moving_average_cost, requires_expiry) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql_insert);
            $stmt->execute([$client_id, $category_id, $sku, trim($data->name), $type, trim($data->unit_of_measure), $mac, $requires_expiry]);
            
            $new_item_id = $pdo->lastInsertId();

            // 2. Insert Stock and Par Level into the LOCAL Branch Table
            $reorder_level = (float)($data->reorder_level ?? 0);
            $sql_stock = "INSERT INTO inv_branch_stock (branch_id, item_id, stock_level, reorder_level) VALUES (?, ?, ?, ?)";
            $stmt_stock = $pdo->prepare($sql_stock);
            $stmt_stock->execute([$branch_id, $new_item_id, $stock_level, $reorder_level]);

            // 3. Ledger Integrity
            if ($stock_level > 0) {
                $sql_ledger = "INSERT INTO inv_transactions (client_id, item_id, type, quantity_changed, cost_at_transaction, remarks) VALUES (?, ?, 'RESTOCK', ?, ?, 'Initial stock upon creation')";
                $stmt_ledger = $pdo->prepare($sql_ledger);
                $stmt_ledger->execute([$client_id, $new_item_id, $stock_level, $mac]);
            }

            // 4. System Audit Log
            $stmt_audit = $pdo->prepare("INSERT INTO system_audit_logs (client_id, admin_id, action_type, target_table, target_id) VALUES (?, ?, 'CREATE', 'inv_items', ?)");
            $stmt_audit->execute([$client_id, $_SESSION['admin_id'], $new_item_id]);

            $pdo->commit();
            echo json_encode(["success" => true, "item_id" => $new_item_id, "message" => "Item created successfully."]);
            break;

        default:
            http_response_code(405);
            echo json_encode(["error" => "Method not allowed"]);
            break;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    echo json_encode(["error" => $e->getMessage()]);
}
?>