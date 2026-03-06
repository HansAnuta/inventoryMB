<?php
// api/stocktakes.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['current_branch_id'])) {
    http_response_code(401); echo json_encode(["error" => "Unauthorized access."]); exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$client_id = $_SESSION['client_id'];
$branch_id = $_SESSION['current_branch_id'];
$admin_id = $_SESSION['admin_id'];

try {
    switch ($method) {
        case 'GET':
            // Fetch past stocktakes
            $stmt = $pdo->prepare("SELECT s.*, w.username as admin_name 
                                   FROM inv_stocktakes s 
                                   JOIN web_admins w ON s.created_by = w.admin_id 
                                   WHERE s.branch_id = ? ORDER BY s.created_at DESC");
            $stmt->execute([$branch_id]);
            echo json_encode($stmt->fetchAll());
            break;

        case 'POST':
            // Submit a Physical Count
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->counts) || !is_array($data->counts)) throw new Exception("No counts provided.");

            $pdo->beginTransaction();

            // 1. Create the Master Stocktake Record
            $stmt_st = $pdo->prepare("INSERT INTO inv_stocktakes (client_id, branch_id, status, created_by, completed_at) VALUES (?, ?, 'completed', ?, CURRENT_TIMESTAMP)");
            $stmt_st->execute([$client_id, $branch_id, $admin_id]);
            $stocktake_id = $pdo->lastInsertId();

            // Prepare reusable queries
            $stmt_get_stock = $pdo->prepare("SELECT stock_level FROM inv_branch_stock WHERE item_id = ? AND branch_id = ? FOR UPDATE");
            $stmt_st_item = $pdo->prepare("INSERT INTO inv_stocktake_items (stocktake_id, item_id, expected_qty, counted_qty, variance) VALUES (?, ?, ?, ?, ?)");
            $stmt_update_stock = $pdo->prepare("UPDATE inv_branch_stock SET stock_level = ? WHERE item_id = ? AND branch_id = ?");
            $stmt_get_mac = $pdo->prepare("SELECT moving_average_cost FROM inv_items WHERE item_id = ?");
            $stmt_log_tx = $pdo->prepare("INSERT INTO inv_transactions (client_id, item_id, type, quantity_changed, cost_at_transaction, remarks) VALUES (?, ?, 'ADJUSTMENT', ?, ?, 'Physical Stocktake')");

            foreach ($data->counts as $count) {
                $item_id = (int)$count->item_id;
                $counted_qty = (float)$count->counted_qty;

                // Lock and get current stock
                $stmt_get_stock->execute([$item_id, $branch_id]);
                $current = $stmt_get_stock->fetch();
                $expected_qty = $current ? (float)$current['stock_level'] : 0;
                
                $variance = $counted_qty - $expected_qty;

                // Log the stocktake item
                $stmt_st_item->execute([$stocktake_id, $item_id, $expected_qty, $counted_qty, $variance]);

                // If there is a variance, we must adjust the database!
                if ($variance != 0) {
                    $stmt_update_stock->execute([$counted_qty, $item_id, $branch_id]);

                    $stmt_get_mac->execute([$item_id]);
                    $mac = $stmt_get_mac->fetchColumn() ?: 0;
                    
                    // Log to ledger
                    $stmt_log_tx->execute([$client_id, $item_id, $variance, $mac]);
                }
            }

            $pdo->commit();
            echo json_encode(["success" => true, "message" => "Physical count submitted. Variances automatically adjusted!"]);
            break;

        default:
            http_response_code(405); echo json_encode(["error" => "Method not allowed"]); break;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400); echo json_encode(["error" => $e->getMessage()]);
}
?>