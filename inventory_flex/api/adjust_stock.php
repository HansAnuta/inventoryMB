<?php
// api/adjust_stock.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['current_branch_id'])) {
    http_response_code(401); echo json_encode(["error" => "Unauthorized"]); exit;
}

$client_id = $_SESSION['client_id'];
$branch_id = $_SESSION['current_branch_id']; // Target the specific branch
$data = json_decode(file_get_contents("php://input"));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($data->item_id) || empty($data->action_type) || empty($data->reason) || empty($data->quantity) || $data->quantity <= 0) {
        http_response_code(400); echo json_encode(["error" => "All fields required. Quantity > 0."]); exit;
    }

    try {
        $pdo->beginTransaction();

        // 1. Lock and fetch the current item (Join Master Item with Local Branch Stock)
        $stmt_lock = $pdo->prepare("
            SELECT i.name, i.moving_average_cost, bs.stock_level 
            FROM inv_items i 
            JOIN inv_branch_stock bs ON i.item_id = bs.item_id 
            WHERE i.item_id = ? AND bs.branch_id = ? FOR UPDATE
        ");
        $stmt_lock->execute([$data->item_id, $branch_id]);
        $item = $stmt_lock->fetch();

        if (!$item) throw new Exception("Item not found in this branch.");

        $qty_to_adjust = (float)$data->quantity;
        
        if ($data->action_type === 'deduct') {
            if ($item['stock_level'] < $qty_to_adjust) {
                throw new Exception("Cannot deduct more than current stock level.");
            }
            $qty_to_adjust = -$qty_to_adjust;
        }

        // 2. Update Branch Stock
        $stmt_update = $pdo->prepare("UPDATE inv_branch_stock SET stock_level = stock_level + ? WHERE item_id = ? AND branch_id = ?");
        $stmt_update->execute([$qty_to_adjust, $data->item_id, $branch_id]);

        // 3. Log the transaction in the ledger
        $stmt_log = $pdo->prepare("INSERT INTO inv_transactions (client_id, item_id, type, quantity_changed, cost_at_transaction, remarks) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt_log->execute([
            $client_id, $data->item_id, $data->reason, $qty_to_adjust, 
            $item['moving_average_cost'], trim($data->remarks ?? 'Manual adjustment')
        ]);

        $pdo->commit();
        echo json_encode(["success" => true, "message" => "Stock adjusted successfully."]);

    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode(["error" => $e->getMessage()]);
    }
}
?>