<?php
// api/webhook_sale.php
include_once 'middleware_api_auth.php'; 

$data = json_decode(file_get_contents("php://input"));
$client_id = $GLOBALS['api_client_id'];

if (empty($data->transaction_id) || empty($data->items) || !is_array($data->items)) {
    http_response_code(400); echo json_encode(["error" => "Invalid payload structure."]); exit;
}

try {
    $pdo->beginTransaction();

    // 1. IDEMPOTENCY CHECK
    $stmt_check = $pdo->prepare("SELECT status FROM processed_webhooks WHERE webhook_id = ? AND client_id = ?");
    $stmt_check->execute([$data->transaction_id, $client_id]);
    if ($stmt_check->fetch()) {
        $pdo->commit();
        echo json_encode(["success" => true, "message" => "Transaction already processed."]);
        exit;
    }

    // 2. IDENTIFY THE BRANCH (Default to HQ if POS doesn't send a branch_id)
    $branch_id = !empty($data->branch_id) ? (int)$data->branch_id : null;
    if (!$branch_id) {
        $stmt_hq = $pdo->prepare("SELECT branch_id FROM inv_branches WHERE client_id = ? AND is_hq = TRUE LIMIT 1");
        $stmt_hq->execute([$client_id]);
        $hq = $stmt_hq->fetch();
        if (!$hq) throw new Exception("No branch configuration found for this client.");
        $branch_id = $hq['branch_id'];
    }

    // 3. PREPARE REUSABLE STATEMENTS
    $stmt_get_bom = $pdo->prepare("SELECT item_id, quantity_needed, yield_percent FROM bom_mappings WHERE client_id = ? AND external_product_id = ? AND (external_variant_id = ? OR external_variant_id IS NULL)");    $stmt_update_stock = $pdo->prepare("UPDATE inv_branch_stock SET stock_level = stock_level - ? WHERE item_id = ? AND branch_id = ?");
    $stmt_get_mac = $pdo->prepare("SELECT moving_average_cost FROM inv_items WHERE item_id = ?");
    $stmt_log_tx = $pdo->prepare("INSERT INTO inv_transactions (client_id, item_id, type, quantity_changed, cost_at_transaction, external_reference_id, remarks) VALUES (?, ?, 'SALE', ?, ?, ?, ?)");
    
    // FIFO BATCH ENGINE PREP
    $stmt_get_batches = $pdo->prepare("SELECT batch_id, qty_remaining FROM inv_batches WHERE item_id = ? AND branch_id = ? AND qty_remaining > 0 ORDER BY ISNULL(expiry_date), expiry_date ASC, received_at ASC FOR UPDATE");
    $stmt_update_batch = $pdo->prepare("UPDATE inv_batches SET qty_remaining = qty_remaining - ? WHERE batch_id = ?");

    // 4. PROCESS EACH SOLD ITEM
    foreach ($data->items as $sold_item) {
        $stmt_get_bom->execute([$client_id, $sold_item->external_product_id, $sold_item->external_variant_id ?? null]);
        $ingredients = $stmt_get_bom->fetchAll();

        foreach ($ingredients as $ing) {
            // NEW YIELD MATH: (Qty Needed / (Yield% / 100)) * Sold Qty
            $yield_decimal = (float)$ing['yield_percent'] / 100;
            if ($yield_decimal <= 0) $yield_decimal = 1; // Prevent division by zero
            
            $raw_qty_required = $ing['quantity_needed'] / $yield_decimal;
            $total_deduction = $raw_qty_required * (float)$sold_item->quantity_sold;
            
            $item_id = $ing['item_id'];
            $item_id = $ing['item_id'];

            // A. UPDATE MASTER STOCK (ALLOW NEGATIVE ANOMALIES)
            $stmt_update_stock->execute([$total_deduction, $item_id, $branch_id]);

            // B. FIFO BATCH DEDUCTION ENGINE
            $qty_left_to_deduct = $total_deduction;
            $stmt_get_batches->execute([$item_id, $branch_id]);
            $available_batches = $stmt_get_batches->fetchAll();

            foreach ($available_batches as $batch) {
                if ($qty_left_to_deduct <= 0) break;

                $qty_to_take = min($qty_left_to_deduct, (float)$batch['qty_remaining']);
                $stmt_update_batch->execute([$qty_to_take, $batch['batch_id']]);
                
                $qty_left_to_deduct -= $qty_to_take;
            }
            // Note: If $qty_left_to_deduct is still > 0 here, it means the stock is officially in the negatives!
            // The batch engine just leaves the remaining deduction unassigned to a batch, which is correct for negative anomalies.

            // C. LOG LEDGER TRANSACTION
            $stmt_get_mac->execute([$item_id]);
            $mac = $stmt_get_mac->fetchColumn() ?: 0;
            
            $stmt_log_tx->execute([
                $client_id, $item_id, -$total_deduction, $mac, 
                $data->transaction_id, "POS Sale: " . $sold_item->external_product_id
            ]);
        }
    }

    // 5. MARK WEBHOOK PROCESSED
    $stmt_mark = $pdo->prepare("INSERT INTO processed_webhooks (webhook_id, client_id, status) VALUES (?, ?, 'processed')");
    $stmt_mark->execute([$data->transaction_id, $client_id]);

    $pdo->commit();
    echo json_encode(["success" => true, "message" => "Inventory updated via FIFO for TX: " . $data->transaction_id]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400); 
    echo json_encode(["error" => $e->getMessage()]);
}
?>