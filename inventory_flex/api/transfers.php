<?php
// api/transfers.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['current_branch_id'])) {
    http_response_code(401); echo json_encode(["error" => "Unauthorized access."]); exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$client_id = $_SESSION['client_id'];
$branch_id = $_SESSION['current_branch_id']; // The branch the admin is currently logged into
$admin_id = $_SESSION['admin_id'];

try {
    switch ($method) {
        case 'GET':
            if (isset($_GET['action']) && $_GET['action'] === 'branches') {
                // Fetch destination branches (exclude current branch)
                $stmt = $pdo->prepare("SELECT branch_id, branch_name FROM inv_branches WHERE client_id = ? AND branch_id != ?");
                $stmt->execute([$client_id, $branch_id]);
                echo json_encode($stmt->fetchAll());
                exit;
            }

            // Fetch Inbound and Outbound transfers for this specific branch
            $stmt = $pdo->prepare("
                SELECT t.*, b_from.branch_name as from_branch, b_to.branch_name as to_branch,
                       (SELECT COUNT(*) FROM inv_transfer_items WHERE transfer_id = t.transfer_id) as total_items
                FROM inv_transfers t
                JOIN inv_branches b_from ON t.from_branch_id = b_from.branch_id
                JOIN inv_branches b_to ON t.to_branch_id = b_to.branch_id
                WHERE (t.from_branch_id = ? OR t.to_branch_id = ?) AND t.client_id = ?
                ORDER BY t.created_at DESC
            ");
            $stmt->execute([$branch_id, $branch_id, $client_id]);
            
            // Also fetch the line items for the UI Modals
            $transfers = $stmt->fetchAll();
            $stmt_items = $pdo->prepare("SELECT ti.*, i.name, i.unit_of_measure FROM inv_transfer_items ti JOIN inv_items i ON ti.item_id = i.item_id WHERE ti.transfer_id = ?");
            
            foreach ($transfers as &$t) {
                $stmt_items->execute([$t['transfer_id']]);
                $t['items'] = $stmt_items->fetchAll();
            }

            echo json_encode($transfers);
            break;

        case 'POST':
            // 1. DRAFT & SEND TRANSFER (Deducts stock from sender via FIFO)
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->to_branch_id) || empty($data->items)) throw new Exception("Destination branch and items required.");

            $pdo->beginTransaction();

            $stmt_transfer = $pdo->prepare("INSERT INTO inv_transfers (client_id, from_branch_id, to_branch_id, created_by) VALUES (?, ?, ?, ?)");
            $stmt_transfer->execute([$client_id, $branch_id, $data->to_branch_id, $admin_id]);
            $transfer_id = $pdo->lastInsertId();

            $stmt_item = $pdo->prepare("INSERT INTO inv_transfer_items (transfer_id, item_id, qty) VALUES (?, ?, ?)");
            $stmt_update_stock = $pdo->prepare("UPDATE inv_branch_stock SET stock_level = stock_level - ? WHERE item_id = ? AND branch_id = ?");
            $stmt_get_mac = $pdo->prepare("SELECT moving_average_cost FROM inv_items WHERE item_id = ?");
            $stmt_log_tx = $pdo->prepare("INSERT INTO inv_transactions (client_id, item_id, type, quantity_changed, cost_at_transaction, remarks) VALUES (?, ?, 'TRANSFER_OUT', ?, ?, ?)");
            
            $stmt_get_batches = $pdo->prepare("SELECT batch_id, qty_remaining FROM inv_batches WHERE item_id = ? AND branch_id = ? AND qty_remaining > 0 ORDER BY ISNULL(expiry_date), expiry_date ASC, received_at ASC FOR UPDATE");
            $stmt_update_batch = $pdo->prepare("UPDATE inv_batches SET qty_remaining = qty_remaining - ? WHERE batch_id = ?");

            foreach ($data->items as $item) {
                $qty = (float)$item->qty;
                if ($qty <= 0) continue;

                $stmt_item->execute([$transfer_id, $item->item_id, $qty]);
                
                // Deduct sender stock (Allows negatives if anomaly exists)
                $stmt_update_stock->execute([$qty, $item->item_id, $branch_id]);

                // FIFO Batch Deduction
                $qty_left = $qty;
                $stmt_get_batches->execute([$item->item_id, $branch_id]);
                $batches = $stmt_get_batches->fetchAll();

                foreach ($batches as $batch) {
                    if ($qty_left <= 0) break;
                    $take = min($qty_left, (float)$batch['qty_remaining']);
                    $stmt_update_batch->execute([$take, $batch['batch_id']]);
                    $qty_left -= $take;
                }

                $stmt_get_mac->execute([$item->item_id]);
                $mac = $stmt_get_mac->fetchColumn() ?: 0;
                $stmt_log_tx->execute([$client_id, $item->item_id, -$qty, $mac, "Sent to Branch ID: " . $data->to_branch_id]);
            }

            $pdo->commit();
            echo json_encode(["success" => true, "message" => "Transfer Sent successfully."]);
            break;

        case 'PUT':
            // 2. ACCEPT TRANSFER (Adds stock to receiver)
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->transfer_id)) throw new Exception("Transfer ID required.");

            $pdo->beginTransaction();

            $stmt_check = $pdo->prepare("SELECT * FROM inv_transfers WHERE transfer_id = ? AND to_branch_id = ? AND status = 'pending' FOR UPDATE");
            $stmt_check->execute([$data->transfer_id, $branch_id]);
            $transfer = $stmt_check->fetch();

            if (!$transfer) throw new Exception("Transfer not found or already processed.");

            $stmt_get_items = $pdo->prepare("SELECT * FROM inv_transfer_items WHERE transfer_id = ?");
            $stmt_get_items->execute([$data->transfer_id]);
            $items = $stmt_get_items->fetchAll();

            $stmt_update_stock = $pdo->prepare("INSERT INTO inv_branch_stock (branch_id, item_id, stock_level) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE stock_level = stock_level + ?");
            $stmt_insert_batch = $pdo->prepare("INSERT INTO inv_batches (client_id, branch_id, item_id, qty_initial, qty_remaining, landed_cost) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_get_mac = $pdo->prepare("SELECT moving_average_cost FROM inv_items WHERE item_id = ?");
            $stmt_log_tx = $pdo->prepare("INSERT INTO inv_transactions (client_id, item_id, type, quantity_changed, cost_at_transaction, remarks) VALUES (?, ?, 'TRANSFER_IN', ?, ?, ?)");

            foreach ($items as $item) {
                $qty = (float)$item['qty'];
                
                // Add stock to receiver
                $stmt_update_stock->execute([$branch_id, $item['item_id'], $qty, $qty]);

                // Create a receiving batch using the master MAC
                $stmt_get_mac->execute([$item['item_id']]);
                $mac = $stmt_get_mac->fetchColumn() ?: 0;
                
                $stmt_insert_batch->execute([$client_id, $branch_id, $item['item_id'], $qty, $qty, $mac]);
                $stmt_log_tx->execute([$client_id, $item['item_id'], $qty, $mac, "Received from Branch ID: " . $transfer['from_branch_id']]);
            }

            // Mark as completed
            $stmt_complete = $pdo->prepare("UPDATE inv_transfers SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE transfer_id = ?");
            $stmt_complete->execute([$data->transfer_id]);

            $pdo->commit();
            echo json_encode(["success" => true, "message" => "Transfer Accepted. Stock updated."]);
            break;

        default:
            http_response_code(405); echo json_encode(["error" => "Method not allowed"]); break;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400); echo json_encode(["error" => $e->getMessage()]);
}
?>