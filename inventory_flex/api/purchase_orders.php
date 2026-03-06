<?php
// api/purchase_orders.php
session_start();
include_once 'middleware_csrf.php';
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

// Enterprise Security: Ensure admin is logged in and assigned to a branch
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['current_branch_id'])) {
    http_response_code(401); 
    echo json_encode(["error" => "Unauthorized access."]); 
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$client_id = $_SESSION['client_id'];
$branch_id = $_SESSION['current_branch_id'];
$admin_id = $_SESSION['admin_id'];

try {
    switch ($method) {
        case 'GET':
            if (isset($_GET['po_id'])) {
                // Fetch specific line items for a PO (used for the Receiving modal)
                $stmt = $pdo->prepare("SELECT pi.*, i.name, i.unit_of_measure, i.requires_expiry 
                                       FROM inv_po_items pi 
                                       JOIN inv_items i ON pi.item_id = i.item_id 
                                       WHERE pi.po_id = ?");
                $stmt->execute([$_GET['po_id']]);
                echo json_encode($stmt->fetchAll());
            } else {
                // Fetch all POs for this branch
                $stmt = $pdo->prepare("SELECT po.*, s.name as supplier_name 
                                       FROM inv_purchase_orders po 
                                       JOIN inv_suppliers s ON po.supplier_id = s.supplier_id 
                                       WHERE po.branch_id = ? AND po.client_id = ? 
                                       ORDER BY po.created_at DESC");
                $stmt->execute([$branch_id, $client_id]);
                echo json_encode($stmt->fetchAll());
            }
            break;

        case 'POST':
            // Draft a new Purchase Order
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->supplier_id) || empty($data->items)) {
                throw new Exception("Supplier and Items are required.");
            }

            $pdo->beginTransaction();
            
            // Generate a unique PO Number
            $po_number = "PO-" . strtoupper(substr(uniqid(), -6));
            $shipping_fee = (float)($data->shipping_fee ?? 0);

            // 1. Create the Master PO
            $stmt_po = $pdo->prepare("INSERT INTO inv_purchase_orders (client_id, branch_id, supplier_id, po_number, status, shipping_fee, created_by) VALUES (?, ?, ?, ?, 'ordered', ?, ?)");
            $stmt_po->execute([$client_id, $branch_id, $data->supplier_id, $po_number, $shipping_fee, $admin_id]);
            $po_id = $pdo->lastInsertId();

            // 2. Insert the Line Items
            $stmt_item = $pdo->prepare("INSERT INTO inv_po_items (po_id, item_id, qty_ordered, unit_cost) VALUES (?, ?, ?, ?)");
            foreach ($data->items as $item) {
                $stmt_item->execute([$po_id, $item->item_id, (float)$item->qty, (float)$item->unit_cost]);
            }

            $pdo->commit();
            echo json_encode(["success" => true, "message" => "Purchase Order created: $po_number"]);
            break;

        case 'PUT':
            // The Smart Receiving Engine
            $data = json_decode(file_get_contents("php://input"));
            if (empty($data->po_id) || empty($data->items)) {
                throw new Exception("PO ID and items to receive are required.");
            }

            $pdo->beginTransaction();

            // A. Calculate total quantity being received right now to accurately distribute shipping fees
            $total_qty_receiving = 0;
            foreach ($data->items as $item) {
                $total_qty_receiving += (float)$item->qty_receiving;
            }
            if ($total_qty_receiving <= 0) throw new Exception("You must receive at least 1 item.");

            // B. Get PO Shipping Fee to distribute across the received items
            $stmt_po = $pdo->prepare("SELECT shipping_fee FROM inv_purchase_orders WHERE po_id = ? FOR UPDATE");
            $stmt_po->execute([$data->po_id]);
            $po = $stmt_po->fetch();
            $distributed_shipping_per_unit = $po['shipping_fee'] / $total_qty_receiving;

            // Prepared statements for the loop
            $stmt_update_po_item = $pdo->prepare("UPDATE inv_po_items SET qty_received = qty_received + ? WHERE po_item_id = ?");
            $stmt_insert_batch = $pdo->prepare("INSERT INTO inv_batches (client_id, branch_id, item_id, po_id, qty_initial, qty_remaining, landed_cost, expiry_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt_update_stock = $pdo->prepare("UPDATE inv_branch_stock SET stock_level = stock_level + ? WHERE branch_id = ? AND item_id = ?");
            $stmt_get_mac = $pdo->prepare("SELECT moving_average_cost FROM inv_items WHERE item_id = ? FOR UPDATE");
            $stmt_update_mac = $pdo->prepare("UPDATE inv_items SET moving_average_cost = ? WHERE item_id = ?");
            $stmt_ledger = $pdo->prepare("INSERT INTO inv_transactions (client_id, item_id, type, quantity_changed, cost_at_transaction, external_reference_id, remarks) VALUES (?, ?, 'RESTOCK', ?, ?, ?, 'Received from PO')");

            // C. Process each received item
            foreach ($data->items as $item) {
                $qty = (float)$item->qty_receiving;
                if ($qty <= 0) continue;

                $stmt_update_po_item->execute([$qty, $item->po_item_id]);
                $landed_cost = (float)$item->unit_cost + $distributed_shipping_per_unit;

                // 3. Create the Smart Batch (with Expiry Date if provided)
                $expiry = !empty($item->expiry_date) ? $item->expiry_date : null;
                $stmt_insert_batch->execute([$client_id, $branch_id, $item->item_id, $data->po_id, $qty, $qty, $landed_cost, $expiry]);

                // 4. Update the Local Branch Stock
                $stmt_update_stock->execute([$qty, $branch_id, $item->item_id]);

                // 5. Recalculate and update the Master MAC
                $stmt_get_mac->execute([$item->item_id]);
                $master_item = $stmt_get_mac->fetch();
                $old_mac = (float)$master_item['moving_average_cost'];
                
                $new_mac = ($old_mac == 0) ? $landed_cost : (($old_mac + $landed_cost) / 2);
                $stmt_update_mac->execute([$new_mac, $item->item_id]);

                // 6. Log in the Ledger
                $stmt_ledger->execute([$client_id, $item->item_id, $qty, $landed_cost, $data->po_id]);
            }

            // D. Check if the entire PO is fulfilled
            $stmt_check = $pdo->prepare("SELECT SUM(qty_ordered) as ord, SUM(qty_received) as rec FROM inv_po_items WHERE po_id = ?");
            $stmt_check->execute([$data->po_id]);
            $check = $stmt_check->fetch();
            
            $new_status = ($check['rec'] >= $check['ord']) ? 'received' : 'partially_received';

            $stmt_po_stat = $pdo->prepare("UPDATE inv_purchase_orders SET status = ? WHERE po_id = ?");
            $stmt_po_stat->execute([$new_status, $data->po_id]);

            $pdo->commit();
            echo json_encode(["success" => true, "message" => "Inventory received and Batches created successfully."]);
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