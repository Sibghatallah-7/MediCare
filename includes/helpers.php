<?php
declare(strict_types=1);

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals((string)$_SESSION['csrf_token'], (string)$_POST['csrf_token']);
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $message = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $message;
}

function money(float|int|string $value): string
{
    return number_format((float)$value, 2);
}

function expired_batch_replacement_expiry(string $purchaseDate): ?string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $purchaseDate);
    if (!$date || $date->format('Y-m-d') !== $purchaseDate) {
        return null;
    }

    $targetMonth = $date->modify('first day of this month')->modify('+2 months');
    $day = min((int)$date->format('j'), (int)$targetMonth->format('t'));
    return $targetMonth
        ->setDate((int)$targetMonth->format('Y'), (int)$targetMonth->format('n'), $day)
        ->modify('+15 days')
        ->format('Y-m-d');
}

function set_medicine_available_stock(PDO $pdo, int $medicineId, ?int $targetQuantity, int $userId): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Stock adjustments must run inside a transaction.');
    }
    if ($targetQuantity !== null && ($targetQuantity < 0 || $targetQuantity > 2147483647)) {
        throw new InvalidArgumentException('Stock quantity is outside the supported range.');
    }

    $query = $pdo->prepare('SELECT id,quantity FROM medicine_batches WHERE medicine_id=? AND expiry_date>CURDATE() ORDER BY expiry_date ASC,id ASC FOR UPDATE');
    $query->execute([$medicineId]);
    $batches = $query->fetchAll();
    $currentQuantity = 0;
    foreach ($batches as $batch) {
        $currentQuantity += (int)$batch['quantity'];
    }

    $newQuantity = $targetQuantity ?? $currentQuantity;
    $difference = $newQuantity - $currentQuantity;
    if ($difference > 0) {
        if (!$batches) {
            throw new RuntimeException('Receive a purchase with a valid batch before increasing this medicine stock.');
        }
        $batchId = (int)$batches[0]['id'];
        $update = $pdo->prepare('UPDATE medicine_batches SET quantity=quantity+? WHERE id=? AND expiry_date>CURDATE()');
        $update->execute([$difference, $batchId]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Could not increase the selected batch stock.');
        }
        $movement = $pdo->prepare("INSERT INTO stock_movements(batch_id,movement_type,quantity,reference_type,reference_id,note,created_by) VALUES(?,'adjustment',?,'medicine_edit',?,'Stock increased through medicine edit',?)");
        $movement->execute([$batchId, $difference, $medicineId, $userId]);
    } elseif ($difference < 0) {
        $remaining = -$difference;
        foreach ($batches as $batch) {
            if ($remaining === 0) {
                break;
            }
            $available = (int)$batch['quantity'];
            $remove = min($available, $remaining);
            if ($remove === 0) {
                continue;
            }
            $batchId = (int)$batch['id'];
            $update = $pdo->prepare('UPDATE medicine_batches SET quantity=quantity-? WHERE id=? AND quantity>=?');
            $update->execute([$remove, $batchId, $remove]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Could not reduce the selected batch stock.');
            }
            $movement = $pdo->prepare("INSERT INTO stock_movements(batch_id,movement_type,quantity,reference_type,reference_id,note,created_by) VALUES(?,'adjustment',?,'medicine_edit',?,'Stock reduced through medicine edit using FEFO',?)");
            $movement->execute([$batchId, -$remove, $medicineId, $userId]);
            $remaining -= $remove;
        }
        if ($remaining !== 0) {
            throw new RuntimeException('The requested stock total could not be reached.');
        }
    }

    return ['before' => $currentQuantity, 'after' => $newQuantity, 'adjustment' => $difference];
}

function clear_resolved_low_stock_alert(PDO $pdo, int $medicineId, int $availableStock, int $reorderLevel): void
{
    if ($availableStock >= $reorderLevel) {
        $pdo->prepare("DELETE FROM notifications WHERE type='low_stock' AND reference_id=?")
            ->execute([$medicineId]);
    }
}

function receive_medicine_stock_batch(
    PDO $pdo,
    int $medicineId,
    int $supplierId,
    string $batchNumber,
    string $purchaseDate,
    string $expiryDate,
    int $quantity,
    float $purchasePrice,
    float $sellingPrice,
    string $notes,
    int $userId,
    string $source
): array {
    if (!$pdo->inTransaction()) {
        throw new LogicException('Receiving stock must run inside a transaction.');
    }

    $purchaseDateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $purchaseDate);
    $expiryDateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
    if (!$purchaseDateValue || $purchaseDateValue->format('Y-m-d') !== $purchaseDate || !$expiryDateValue || $expiryDateValue->format('Y-m-d') !== $expiryDate) {
        throw new RuntimeException('Enter valid purchase and expiry dates.');
    }
    if ($batchNumber === '' || strlen($batchNumber) > 60 || $quantity < 1 || $quantity > 2147483647 || !is_finite($purchasePrice) || !is_finite($sellingPrice) || $purchasePrice < 0 || $sellingPrice < 0) {
        throw new RuntimeException('Enter a valid batch number, quantity and unit prices.');
    }

    $today = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
    if ($expiryDate <= $today) {
        throw new RuntimeException('New expiry date must be in the future.');
    }

    $medicineQuery = $pdo->prepare('SELECT id,brand_name,reorder_level FROM medicines WHERE id=? AND is_active=1 FOR UPDATE');
    $medicineQuery->execute([$medicineId]);
    $medicine = $medicineQuery->fetch();
    if (!$medicine) {
        throw new RuntimeException('Medicine not found or inactive.');
    }

    $supplierQuery = $pdo->prepare('SELECT id FROM suppliers WHERE id=? AND is_active=1 FOR UPDATE');
    $supplierQuery->execute([$supplierId]);
    if (!$supplierQuery->fetch()) {
        throw new RuntimeException('Supplier not found or inactive.');
    }

    $duplicate = $pdo->prepare('SELECT id FROM medicine_batches WHERE medicine_id=? AND batch_number=? FOR UPDATE');
    $duplicate->execute([$medicineId, $batchNumber]);
    if ($duplicate->fetch()) {
        throw new RuntimeException('This batch number already exists for the medicine.');
    }

    $sourceLabel = $source === 'notification' ? 'notification' : 'medicine page';
    $purchaseNumber = 'PO-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    $lineTotal = $quantity * $purchasePrice;
    if (!is_finite($lineTotal)) {
        throw new RuntimeException('Purchase total is outside the supported range.');
    }
    $purchase = $pdo->prepare("INSERT INTO purchases(purchase_number,supplier_id,status,purchase_date,invoice_number,subtotal,total,notes,created_by,received_by) VALUES(?,?,'received',?,?,?,?,?,?,?)");
    $purchase->execute([$purchaseNumber, $supplierId, $purchaseDate, $purchaseNumber, $lineTotal, $lineTotal, $notes, $userId, $userId]);
    $purchaseId = (int)$pdo->lastInsertId();

    $item = $pdo->prepare('INSERT INTO purchase_items(purchase_id,medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,line_total) VALUES(?,?,?,?,?,?,?,?)');
    $item->execute([$purchaseId, $medicineId, $batchNumber, $expiryDate, $quantity, $purchasePrice, $sellingPrice, $lineTotal]);

    $batch = $pdo->prepare('INSERT INTO medicine_batches(medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,created_by) VALUES(?,?,?,?,?,?,?)');
    $batch->execute([$medicineId, $batchNumber, $expiryDate, $quantity, $purchasePrice, $sellingPrice, $userId]);
    $batchId = (int)$pdo->lastInsertId();

    $movement = $pdo->prepare("INSERT INTO stock_movements(batch_id,movement_type,quantity,reference_type,reference_id,note,created_by) VALUES(?,'purchase',?,'purchase',?,?,?)");
    $movement->execute([$batchId, $quantity, $purchaseId, 'Fresh stock received from ' . $sourceLabel, $userId]);
    audit($pdo, 'stock_replenished', 'Received batch ' . $batchNumber . ' for ' . $medicine['brand_name'], $batchId);

    return [
        'batch_id' => $batchId,
        'purchase_id' => $purchaseId,
        'purchase_number' => $purchaseNumber,
        'medicine_name' => (string)$medicine['brand_name'],
        'reorder_level' => (int)$medicine['reorder_level'],
    ];
}

function audit(PDO $pdo, string $action, string $description = '', ?int $targetId = null): void
{
    $pdo->prepare('INSERT INTO audit_logs (user_id, action, description, target_id, ip_address) VALUES (?, ?, ?, ?, ?)')
        ->execute([$_SESSION['user_id'] ?? null, $action, $description, $targetId, $_SERVER['REMOTE_ADDR'] ?? null]);
}

function setting(PDO $pdo, string $key, $default = null)
{
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false ? $default : $value;
}
