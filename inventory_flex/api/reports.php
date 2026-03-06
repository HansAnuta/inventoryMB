<?php
// api/reports.php
session_start();
header("Content-Type: application/json; charset=UTF-8");
include_once 'db_connect.php';

// Enterprise Security
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['client_id']) || !isset($_SESSION['current_branch_id'])) {
    http_response_code(401); exit;
}
$client_id = $_SESSION['client_id'];
$branch_id = $_SESSION['current_branch_id'];

$start_date = $_GET['start'] ?? date('Y-m-01 00:00:00');
$end_date = $_GET['end'] ?? date('Y-m-d 23:59:59');
$item_type = $_GET['item_type'] ?? 'ALL'; 

try {
    // 1. ANOMALIES (Negative Stock)
    $stmt_anomalies = $pdo->prepare("
        SELECT i.name, bs.stock_level 
        FROM inv_branch_stock bs 
        JOIN inv_items i ON bs.item_id = i.item_id 
        WHERE bs.branch_id = ? AND bs.stock_level < 0
    ");
    $stmt_anomalies->execute([$branch_id]);
    $anomalies = $stmt_anomalies->fetchAll();

    // 2. REPLENISHMENT (Low Stock based on Branch Par Level)
    $stmt_rep = $pdo->prepare("
        SELECT i.name, i.unit_of_measure, bs.stock_level, bs.reorder_level, (bs.reorder_level - bs.stock_level) as qty_needed
        FROM inv_branch_stock bs 
        JOIN inv_items i ON bs.item_id = i.item_id 
        WHERE bs.branch_id = ? AND bs.stock_level <= bs.reorder_level AND i.status = 'active'
        ORDER BY qty_needed DESC
    ");
    $stmt_rep->execute([$branch_id]);
    $replenishment = $stmt_rep->fetchAll();

    // 3. EXPIRY RISK (Batches expiring in the next 30 days)
    $stmt_exp = $pdo->prepare("
        SELECT i.name, b.batch_id, b.qty_remaining, i.unit_of_measure, b.expiry_date, DATEDIFF(b.expiry_date, CURRENT_DATE) as days_left 
        FROM inv_batches b 
        JOIN inv_items i ON b.item_id = i.item_id 
        WHERE b.branch_id = ? AND b.qty_remaining > 0 AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY)
        ORDER BY b.expiry_date ASC
    ");
    $stmt_exp->execute([$branch_id]);
    $expiry_risk = $stmt_exp->fetchAll();

    // 4. LEDGER & CHART DATA
    $query = "SELECT t.transaction_id, t.type as tx_type, t.quantity_changed, t.created_at, 
                     i.name, i.type as item_type, i.unit_of_measure
              FROM inv_transactions t
              JOIN inv_items i ON t.item_id = i.item_id
              WHERE t.client_id = :cid AND t.created_at >= :start AND t.created_at <= :end";
    
    $params = [':cid' => $client_id, ':start' => $start_date, ':end' => $end_date];

    if ($item_type !== 'ALL') {
        $query .= " AND i.type = :itype";
        $params[':itype'] = $item_type;
    }
    
    $query .= " ORDER BY t.created_at DESC";
    $stmt_tx = $pdo->prepare($query);
    $stmt_tx->execute($params);
    $transactions = $stmt_tx->fetchAll();

    $chart_data = [
        'SALE' => 0, 'RESTOCK' => 0, 'RETURN_TO_SUPPLIER' => 0, 
        'SPOILAGE' => 0, 'ADJUSTMENT' => 0, 'REFUND' => 0, 
        'TRANSFER_IN' => 0, 'TRANSFER_OUT' => 0
    ];

    foreach ($transactions as $tx) {
        $type = $tx['tx_type'];
        if (isset($chart_data[$type])) {
            $chart_data[$type] += abs((float)$tx['quantity_changed']);
        }
    }

    echo json_encode([
        "success" => true,
        "anomalies" => $anomalies,
        "replenishment" => $replenishment,
        "expiry_risk" => $expiry_risk,
        "chart_data" => $chart_data,
        "ledger" => $transactions
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Failed to load reports: " . $e->getMessage()]);
}
?>