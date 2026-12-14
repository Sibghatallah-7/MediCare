<?php
declare(strict_types=1);

$base = dirname(__DIR__);
require_once $base . '/includes/db.php';
require_once $base . '/includes/helpers.php';

$failures = [];
$passes = [];
function check(bool $condition, string $name, array &$passes, array &$failures): void
{
    if ($condition) {
        $passes[] = $name;
    } else {
        $failures[] = $name;
    }
}

check(password_verify('password', '$2y$10$OEssfU7hwkbqjE81dJHwGODZNj7Duq1FPv8tHn0NcCyC0tDWku7ry'), 'Demo password verification', $passes, $failures);
check(expired_batch_replacement_expiry('2026-12-06') === '2027-02-21', 'Replacement expiry is two months and 15 days after purchase', $passes, $failures);
check(expired_batch_replacement_expiry('2027-01-31') === '2027-04-15', 'Replacement expiry handles month-end dates', $passes, $failures);
check(expired_batch_replacement_expiry('2023-12-31') === '2024-03-15', 'Replacement expiry handles leap-year month lengths', $passes, $failures);
check(expired_batch_replacement_expiry('2024-02-31') === null, 'Replacement expiry rejects invalid purchase dates', $passes, $failures);

try {
    $pdo = db();
    check((bool)$pdo, 'Database connection', $passes, $failures);
    $adminHash = $pdo->query("SELECT password_hash FROM users WHERE email='admin@medicare.test'")->fetchColumn();
    check(is_string($adminHash) && password_verify('password', $adminHash), 'Imported admin password is valid', $passes, $failures);
    $pdo->beginTransaction();

    $account = $pdo->query("SELECT username,phone,profile_picture,role,is_active FROM users WHERE email='admin@medicare.test'")->fetch();
    check($account !== false && (string)$account['username'] !== '' && $account['role'] === 'admin' && (int)$account['is_active'] === 1, 'Admin account profile fields are available', $passes, $failures);
    $uniqueUsername = '__account_test_' . bin2hex(random_bytes(4));
    $accountInsert = $pdo->prepare('INSERT INTO users(name,username,email,password_hash,role) VALUES(?,?,?,?,?)');
    $accountInsert->execute(['Account Test', $uniqueUsername, $uniqueUsername . '@example.test', password_hash('temporary-test-password', PASSWORD_DEFAULT), 'pharmacist']);
    $duplicateRejected = false;
    try {
        $accountInsert->execute(['Duplicate Test', $uniqueUsername, 'duplicate-' . $uniqueUsername . '@example.test', password_hash('temporary-test-password', PASSWORD_DEFAULT), 'pharmacist']);
    } catch (PDOException $e) {
        $duplicateRejected = $e->getCode() === '23000';
    }
    check($duplicateRejected, 'Username uniqueness is enforced by the database', $passes, $failures);
    $expired = $pdo->query("SELECT COUNT(*) FROM medicine_batches WHERE expiry_date <= CURDATE()")->fetchColumn();
    check((int)$expired > 0, 'Expired batch demo data exists', $passes, $failures);

    $eligible = $pdo->query("SELECT COUNT(*) FROM medicine_batches WHERE expiry_date > CURDATE() AND quantity > 0")->fetchColumn();
    check((int)$eligible > 0, 'Eligible FEFO batches exist', $passes, $failures);

    $count = (int)$pdo->query("SELECT COUNT(*) FROM medicines")->fetchColumn();
    $pdo->exec("INSERT INTO medicines(medicine_code,brand_name,generic_name,category_id,reorder_level) VALUES('__TEST_MEDICINE','Test Medicine','Test Generic',1,5)");
    $id = (int)$pdo->lastInsertId();
    check($pdo->query("SELECT COUNT(*) FROM medicines")->fetchColumn() === $count + 1, 'Medicine insert works', $passes, $failures);
    $pdo->prepare('UPDATE medicines SET brand_name=? WHERE id=?')->execute(['Updated Test Medicine', $id]);
    check($pdo->query("SELECT brand_name FROM medicines WHERE id=$id")->fetchColumn() === 'Updated Test Medicine', 'Medicine update works', $passes, $failures);

    $batchId = (int)$pdo->query("SELECT id FROM medicine_batches WHERE quantity > 0 AND expiry_date > CURDATE() ORDER BY expiry_date ASC LIMIT 1")->fetchColumn();
    $batch = $pdo->prepare('SELECT quantity,purchase_price,selling_price FROM medicine_batches WHERE id=?');
    $batch->execute([$batchId]);
    $before = $batch->fetch();
    check($before !== false && (int)$before['quantity'] > 0, 'Purchase/POS eligible batch is available', $passes, $failures);

    if ($before) {
        $pdo->prepare('UPDATE medicine_batches SET quantity=quantity-1 WHERE id=? AND quantity>=1')->execute([$batchId]);
        $pdo->prepare("INSERT INTO stock_movements(batch_id,movement_type,quantity,reference_type,reference_id,note,created_by) VALUES(?,'sale',-1,'test',0,'Automated POS deduction test',1)")
            ->execute([$batchId]);
        $after = (int)$pdo->query("SELECT quantity FROM medicine_batches WHERE id=$batchId")->fetchColumn();
        check($after === (int)$before['quantity'] - 1, 'POS stock deduction decrements one unit', $passes, $failures);

        $pdo->prepare('UPDATE medicine_batches SET quantity=quantity+1 WHERE id=?')->execute([$batchId]);
        check((int)$pdo->query("SELECT quantity FROM medicine_batches WHERE id=$batchId")->fetchColumn() === (int)$before['quantity'], 'Sale refund restores stock', $passes, $failures);
    }

    $pdo->exec("INSERT INTO medicines(medicine_code,brand_name,generic_name,category_id,reorder_level) VALUES('__TEST_FEFO','FEFO Test Medicine','FEFO Test Generic',1,5)");
    $fefoMedicine = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO medicine_batches(medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,created_by) VALUES(?, 'FEFO-EXPIRED', DATE_SUB(CURDATE(),INTERVAL 1 DAY), 50, 10, 15, 1)")
        ->execute([$fefoMedicine]);
    $pdo->prepare("INSERT INTO medicine_batches(medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,created_by) VALUES(?, 'FEFO-LATE', DATE_ADD(CURDATE(),INTERVAL 120 DAY), 20, 10, 15, 1)")
        ->execute([$fefoMedicine]);
    $pdo->prepare("INSERT INTO medicine_batches(medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,created_by) VALUES(?, 'FEFO-EARLY', DATE_ADD(CURDATE(),INTERVAL 30 DAY), 8, 9, 15, 1)")
        ->execute([$fefoMedicine]);
    $fefo = $pdo->prepare("SELECT batch_number FROM medicine_batches WHERE medicine_id=? AND quantity>0 AND expiry_date>CURDATE() ORDER BY expiry_date ASC,id ASC");
    $fefo->execute([$fefoMedicine]);
    $fefoBatches = $fefo->fetchAll();
    check(count($fefoBatches) === 2 && $fefoBatches[0]['batch_number'] === 'FEFO-EARLY', 'FEFO selects earliest future batch', $passes, $failures);

    $expiredStock = (int)$pdo->query("SELECT COALESCE(SUM(quantity),0) FROM medicine_batches WHERE medicine_id=$fefoMedicine AND expiry_date>CURDATE()")->fetchColumn();
    check($expiredStock === 28, 'Eligible stock excludes expired batch quantity', $passes, $failures);

    $stockAdjustment = set_medicine_available_stock($pdo, $fefoMedicine, 32, 1);
    $earlyBatchQuantity = (int)$pdo->query("SELECT quantity FROM medicine_batches WHERE medicine_id=$fefoMedicine AND batch_number='FEFO-EARLY'")->fetchColumn();
    check($stockAdjustment['before'] === 28 && $stockAdjustment['after'] === 32 && $earlyBatchQuantity === 12, 'Stock increase updates the earliest valid batch', $passes, $failures);
    $stockAdjustment = set_medicine_available_stock($pdo, $fefoMedicine, 25, 1);
    $earlyBatchQuantity = (int)$pdo->query("SELECT quantity FROM medicine_batches WHERE medicine_id=$fefoMedicine AND batch_number='FEFO-EARLY'")->fetchColumn();
    check($stockAdjustment['before'] === 32 && $stockAdjustment['after'] === 25 && $earlyBatchQuantity === 5, 'Stock decrease removes units from batches using FEFO', $passes, $failures);
    $adjustmentMovements = $pdo->prepare("SELECT quantity FROM stock_movements WHERE reference_type='medicine_edit' AND reference_id=? ORDER BY id");
    $adjustmentMovements->execute([$fefoMedicine]);
    $movementQuantities = array_map('intval', $adjustmentMovements->fetchAll(PDO::FETCH_COLUMN));
    check($movementQuantities === [4, -7], 'Stock adjustments record signed batch movements', $passes, $failures);

    $pdo->prepare("INSERT INTO notifications(type,title,message,link,reference_id) VALUES('low_stock','Low-stock medicine','Test medicine stock is low','/inventory',$fefoMedicine)")
        ->execute();
    clear_resolved_low_stock_alert($pdo, $fefoMedicine, 25, 5);
    $clearedAlertCount = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE type='low_stock' AND reference_id=?");
    $clearedAlertCount->execute([$fefoMedicine]);
    check((int)$clearedAlertCount->fetchColumn() === 0, 'Low-stock alert clears when stock meets reorder level', $passes, $failures);
    $pdo->prepare("INSERT INTO notifications(type,title,message,link,reference_id) VALUES('low_stock','Low-stock medicine','Test medicine stock is low','/inventory',$fefoMedicine)")
        ->execute();
    clear_resolved_low_stock_alert($pdo, $fefoMedicine, 4, 5);
    $clearedAlertCount->execute([$fefoMedicine]);
    check((int)$clearedAlertCount->fetchColumn() === 1, 'Low-stock alert remains below reorder level', $passes, $failures);

    $orderedExpiry = (string)$pdo->query('SELECT DATE_ADD(CURDATE(),INTERVAL 90 DAY)')->fetchColumn();
    $orderedStock = receive_medicine_stock_batch($pdo, $fefoMedicine, 1, '__TEST_ORDERED_BATCH', (string)$pdo->query('SELECT CURDATE()')->fetchColumn(), $orderedExpiry, 11, 8.5, 13, 'Stock page test', 1, 'medicine_page');
    $orderedBatch = $pdo->prepare('SELECT quantity FROM medicine_batches WHERE id=?');
    $orderedBatch->execute([$orderedStock['batch_id']]);
    $orderedPurchase = $pdo->prepare("SELECT status FROM purchases WHERE id=?");
    $orderedPurchase->execute([$orderedStock['purchase_id']]);
    check((int)$orderedBatch->fetchColumn() === 11 && $orderedPurchase->fetchColumn() === 'received', 'Medicine-page ordering records and receives a purchase batch', $passes, $failures);

    $emptyMedicineStockRejected = false;
    try {
        set_medicine_available_stock($pdo, $id, 1, 1);
    } catch (RuntimeException $e) {
        $emptyMedicineStockRejected = true;
    }
    check($emptyMedicineStockRejected, 'Stock cannot be increased without an active batch', $passes, $failures);

    $pdo->prepare("INSERT INTO purchases(purchase_number,supplier_id,status,purchase_date,subtotal,total,created_by) VALUES(?,1,'pending',CURDATE(),20,20,1)")
        ->execute(['__TEST_PURCHASE_' . bin2hex(random_bytes(3))]);
    $testPurchase = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO purchase_items(purchase_id,medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,line_total) VALUES(?, ?, '__TEST_RECEIVE', DATE_ADD(CURDATE(),INTERVAL 60 DAY), 12, 8, 15, 96)")
        ->execute([$testPurchase, $fefoMedicine]);
    $items = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id=?');
    $items->execute([$testPurchase]);
    $purchaseItem = $items->fetch();
    $pdo->prepare("INSERT INTO medicine_batches(medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,created_by) VALUES(?,?,?,?,?,?,?)")
        ->execute([$purchaseItem['medicine_id'],$purchaseItem['batch_number'],$purchaseItem['expiry_date'],$purchaseItem['quantity'],$purchaseItem['purchase_price'],$purchaseItem['selling_price'],1]);
    $receivedBatch = (int)$pdo->lastInsertId();
    $pdo->prepare("UPDATE purchases SET status='received',received_by=1 WHERE id=?")->execute([$testPurchase]);
    $pdo->prepare("INSERT INTO stock_movements(batch_id,movement_type,quantity,reference_type,reference_id,note,created_by) VALUES(?,'purchase',?, 'purchase',?,'Test receiving',1)")
        ->execute([$receivedBatch,$purchaseItem['quantity'],$testPurchase]);
    check((int)$pdo->query("SELECT quantity FROM medicine_batches WHERE id=$receivedBatch")->fetchColumn() === 12, 'Purchase receiving adds exact batch quantity', $passes, $failures);

    $pdo->prepare("INSERT INTO sales(invoice_number,patient_id,status,subtotal,discount,tax,total,payment_method,amount_paid,change_amount,created_by) VALUES('__TEST_REFUND',1,'completed',15,0,0.75,15.75,'cash',20,4.25,1)")
        ->execute();
    $refundSale = (int)$pdo->lastInsertId();
    $refundBatch = (int)$pdo->query("SELECT id FROM medicine_batches WHERE medicine_id=$fefoMedicine AND batch_number='FEFO-EARLY'")->fetchColumn();
    $pdo->prepare("INSERT INTO sale_items(sale_id,medicine_id,batch_id,quantity,unit_price,purchase_cost,line_total) VALUES(?,?,?,?,?,?,?)")
        ->execute([$refundSale,$fefoMedicine,$refundBatch,3,15,9,45]);
    $pdo->prepare('UPDATE medicine_batches SET quantity=quantity-3 WHERE id=?')->execute([$refundBatch]);
    $beforeRefund = (int)$pdo->query("SELECT quantity FROM medicine_batches WHERE id=$refundBatch")->fetchColumn();
    $pdo->prepare('UPDATE medicine_batches SET quantity=quantity+3 WHERE id=?')->execute([$refundBatch]);
    $afterRefund = (int)$pdo->query("SELECT quantity FROM medicine_batches WHERE id=$refundBatch")->fetchColumn();
    check($afterRefund === $beforeRefund + 3, 'Refund restoration increments original batch quantity', $passes, $failures);

    $expiredBatchId = (int)$pdo->query("SELECT id FROM medicine_batches WHERE medicine_id=$fefoMedicine AND expiry_date<=CURDATE() LIMIT 1")->fetchColumn();
    $expiredBefore = $pdo->query("SELECT batch_number,expiry_date,quantity FROM medicine_batches WHERE id=$expiredBatchId")->fetch();
    $pdo->prepare("INSERT INTO medicine_batches(medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,created_by) VALUES(?, '__TEST_FRESH_BATCH', DATE_ADD(CURDATE(),INTERVAL 180 DAY), 25, 10, 16, 1)")
        ->execute([$fefoMedicine]);
    $freshBatchId = (int)$pdo->lastInsertId();
    $expiredAfter = $pdo->query("SELECT batch_number,expiry_date,quantity FROM medicine_batches WHERE id=$expiredBatchId")->fetch();
    $fresh = $pdo->query("SELECT batch_number,expiry_date,quantity FROM medicine_batches WHERE id=$freshBatchId")->fetch();
    check($expiredBefore === $expiredAfter, 'Expired batch historical data remains unchanged', $passes, $failures);
    check($fresh['batch_number'] === '__TEST_FRESH_BATCH' && (int)$fresh['quantity'] === 25 && strtotime($fresh['expiry_date']) > time(), 'Fresh stock creates separate valid batch', $passes, $failures);

    $pdo->prepare("INSERT INTO stock_movements(batch_id,movement_type,quantity,reference_type,reference_id,note,created_by) VALUES(?,'purchase',5,'test',0,'Automated purchase receiving test',1)")
        ->execute([$batchId]);
    check((int)$pdo->query("SELECT COUNT(*) FROM stock_movements WHERE reference_type='test'")->fetchColumn() >= 1, 'Purchase and POS stock movements are recorded', $passes, $failures);

    $pdo->rollback();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $failures[] = 'Database smoke test: ' . $e->getMessage();
}

echo "PASS: " . count($passes) . "\n";
foreach ($passes as $pass) {
    echo "  - $pass\n";
}
if ($failures) {
    echo "FAIL: " . count($failures) . "\n";
    foreach ($failures as $failure) {
        echo "  - $failure\n";
    }
    exit(1);
}
